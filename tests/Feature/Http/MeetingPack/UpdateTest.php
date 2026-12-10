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

    public function test_published_and_archived_packs_can_also_be_updated(): void
    {
        $admin = User::factory()->admin()->create();

        foreach ([MeetingPack::factory()->published()->create(), MeetingPack::factory()->archived()->create()] as $pack) {
            $this->actingAs($admin)->patch(route('admin.meeting-packs.update', $pack), $this->validInput(['price' => 12000]));

            // 価格改定のため、公開中・アーカイブでも編集できる
            $this->assertSame(12000, $pack->refresh()->price);
        }
    }

    public function test_status_in_input_is_ignored(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->draft()->create();

        // 開発者ツールなどで status=published を足して送っても、状態は変わらない
        $this->actingAs($admin)->patch(route('admin.meeting-packs.update', $pack), $this->validInput(['status' => 'published']));

        $this->assertSame(MeetingPackStatus::Draft, $pack->refresh()->status);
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
