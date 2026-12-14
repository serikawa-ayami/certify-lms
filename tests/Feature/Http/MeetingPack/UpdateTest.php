<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 面談パックの編集（GET /admin/meeting-packs/{plan}/edit・PATCH /admin/meeting-packs/{plan}）を検証する Feature テスト。
 * 編集画面・保存の結果・状態は変わらない・作成者は変わらない・空欄の扱い・入力エラー・管理者以外の 403 を確認する。
 */
class UpdateTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 編集画面 ----------

    public function test_admin_can_open_edit_page_with_current_values(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->create(['name' => '今の SKU 名']);

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.edit', $pack));

        $response->assertOk();
        $response->assertSee('今の SKU 名');
    }

    public function test_student_and_coach_cannot_open_edit_page(): void
    {
        $pack = MeetingPack::factory()->create();

        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.meeting-packs.edit', $pack))->assertForbidden();
        }
    }

    // ---------- 保存 ----------

    public function test_admin_can_update_pack_and_is_redirected_to_show(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->create();

        $response = $this->actingAs($admin)->patch(route('admin.meeting-packs.update', $pack), $this->validInput());

        $response->assertRedirect(route('admin.meeting-packs.show', $pack));
        $response->assertSessionHas('success', '面談パックを更新しました。');
        $pack->refresh();
        $this->assertSame('新しい SKU 名', $pack->name);
        $this->assertSame('新しい説明', $pack->description);
        $this->assertSame(5, $pack->meeting_count);
        $this->assertSame(14000, $pack->price);
        $this->assertSame('price_new', $pack->stripe_price_id);
        $this->assertSame(25, $pack->sort_order);
    }

    public function test_status_in_input_is_ignored(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->draft()->create();

        // 開発者ツールなどで status=published を足して送っても、状態は変わらない
        $this->actingAs($admin)->patch(route('admin.meeting-packs.update', $pack), $this->validInput(['status' => 'published']));

        $this->assertSame(MeetingPackStatus::Draft, $pack->refresh()->status);
    }

    public function test_archived_pack_is_updated_in_place(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->archived()->create();

        $response = $this->actingAs($admin)->patch(route('admin.meeting-packs.update', $pack), $this->validInput(['price' => 12000]));

        // アーカイブのパックは、新しいパックを作らずにそのまま更新する
        $response->assertRedirect(route('admin.meeting-packs.show', $pack));
        $response->assertSessionHas('success', '面談パックを更新しました。');
        $this->assertSame(1, MeetingPack::count());
        $this->assertSame(12000, $pack->refresh()->price);
        $this->assertSame(MeetingPackStatus::Archived, $pack->status);
    }

    // ---------- 公開中のパックの編集（新しいパックを作り、変更前をアーカイブ） ----------

    public function test_editing_published_pack_creates_new_published_pack_and_archives_old_one(): void
    {
        $creator = User::factory()->admin()->create();
        $editor = User::factory()->admin()->create();
        $old = MeetingPack::factory()->published()->create([
            'name' => '5 回パック',
            'price' => 15000,
            'sort_order' => 20,
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ]);

        $response = $this->actingAs($editor)->patch(route('admin.meeting-packs.update', $old), $this->validInput());

        $new = MeetingPack::whereKeyNot($old->id)->sole();

        // 新しいパックの詳細へ移動し、変更前をアーカイブしたことも伝える
        $response->assertRedirect(route('admin.meeting-packs.show', $new));
        $response->assertSessionHas('success', '面談パックを更新しました。変更前の面談パックはアーカイブしました。');

        // 新しいパック：入力した内容で「公開中」。作成者・最終更新者は編集した管理者
        $this->assertSame(MeetingPackStatus::Published, $new->status);
        $this->assertSame('新しい SKU 名', $new->name);
        $this->assertSame('新しい説明', $new->description);
        $this->assertSame(5, $new->meeting_count);
        $this->assertSame(14000, $new->price);
        $this->assertSame('price_new', $new->stripe_price_id);
        $this->assertSame(25, $new->sort_order);
        $this->assertSame($editor->id, $new->created_by_user_id);
        $this->assertSame($editor->id, $new->updated_by_user_id);

        // 変更前のパック：内容は変えずに「アーカイブ」。最終更新者だけ編集した管理者に変わる
        $old->refresh();
        $this->assertSame(MeetingPackStatus::Archived, $old->status);
        $this->assertSame('5 回パック', $old->name);
        $this->assertSame(15000, $old->price);
        $this->assertSame(20, $old->sort_order);
        $this->assertSame($creator->id, $old->created_by_user_id);
        $this->assertSame($editor->id, $old->updated_by_user_id);
    }

    public function test_new_pack_inherits_sort_order_when_left_empty(): void
    {
        $admin = User::factory()->admin()->create();
        $old = MeetingPack::factory()->published()->create(['sort_order' => 30]);

        $this->actingAs($admin)->patch(route('admin.meeting-packs.update', $old), $this->validInput(['sort_order' => '']));

        // 受講生の購入画面で並ぶ位置が変わらないように、変更前のパックの並び順を引き継ぐ
        $this->assertSame(30, MeetingPack::whereKeyNot($old->id)->sole()->sort_order);
    }

    public function test_saving_published_pack_without_changes_does_not_create_new_pack(): void
    {
        $creator = User::factory()->admin()->create();
        $editor = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->published()->create([
            'name' => '5 回パック',
            'description' => '説明',
            'meeting_count' => 5,
            'price' => 15000,
            'stripe_price_id' => 'price_123',
            'sort_order' => 20,
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ]);

        // 編集画面の値をそのまま送る（数字はフォームから文字として届く。並び順は空欄）
        $response = $this->actingAs($editor)->patch(route('admin.meeting-packs.update', $pack), [
            'name' => '5 回パック',
            'description' => '説明',
            'meeting_count' => '5',
            'price' => '15000',
            'stripe_price_id' => 'price_123',
            'sort_order' => '',
        ]);

        $response->assertRedirect(route('admin.meeting-packs.show', $pack));
        $response->assertSessionHas('info', '変更がなかったため、面談パックは更新していません。');
        $this->assertSame(1, MeetingPack::count());
        $pack->refresh();
        $this->assertSame(MeetingPackStatus::Published, $pack->status);
        $this->assertSame($creator->id, $pack->updated_by_user_id);
    }

    public function test_only_updater_changes_and_creator_stays_the_same(): void
    {
        $creator = User::factory()->admin()->create();
        $editor = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->create([
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ]);

        $this->actingAs($editor)->patch(route('admin.meeting-packs.update', $pack), $this->validInput());

        $pack->refresh();
        $this->assertSame($creator->id, $pack->created_by_user_id);
        $this->assertSame($editor->id, $pack->updated_by_user_id);
    }

    public function test_empty_sort_order_keeps_current_value_and_empty_optional_fields_become_null(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->create([
            'sort_order' => 40,
            'description' => '今の説明',
            'stripe_price_id' => 'price_old',
        ]);

        $this->actingAs($admin)->patch(route('admin.meeting-packs.update', $pack), $this->validInput([
            'sort_order' => '',
            'description' => '',
            'stripe_price_id' => '',
        ]));

        $pack->refresh();
        $this->assertSame(40, $pack->sort_order);
        $this->assertNull($pack->description);
        $this->assertNull($pack->stripe_price_id);
    }

    // ---------- 入力エラー ----------

    public function test_invalid_input_shows_japanese_errors_and_pack_is_not_changed(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->create(['name' => '今の SKU 名']);

        $response = $this->actingAs($admin)->patch(route('admin.meeting-packs.update', $pack), $this->validInput([
            'name' => '',
            'meeting_count' => 0,
            'price' => 1000001,
        ]));

        $response->assertSessionHasErrors([
            'name' => 'SKU 名 を入力してください。',
            'meeting_count' => '面談回数 は 1 以上の値を指定してください。',
            'price' => '価格 は 1000000 以下の値を指定してください。',
        ]);
        $this->assertSame('今の SKU 名', $pack->refresh()->name);
    }

    // ---------- 管理者以外 ----------

    public function test_student_and_coach_cannot_update_pack(): void
    {
        $pack = MeetingPack::factory()->create(['name' => '今の SKU 名']);

        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->patch(route('admin.meeting-packs.update', $pack), $this->validInput())->assertForbidden();
        }

        $this->assertSame('今の SKU 名', $pack->refresh()->name);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $pack = MeetingPack::factory()->create();

        $this->patch(route('admin.meeting-packs.update', $pack), $this->validInput())->assertRedirect(route('login'));
    }

    /**
     * 正しい入力。$overrides で一部の項目だけ書き換える。
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function validInput(array $overrides = []): array
    {
        return array_merge([
            'name' => '新しい SKU 名',
            'description' => '新しい説明',
            'meeting_count' => 5,
            'price' => 14000,
            'stripe_price_id' => 'price_new',
            'sort_order' => 25,
        ], $overrides);
    }
}
