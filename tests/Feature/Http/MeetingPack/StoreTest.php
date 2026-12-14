<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 面談パックの新規作成（GET /admin/meeting-packs/create・POST /admin/meeting-packs）を検証する Feature テスト。
 * 作成画面・保存の結果・状態は必ず下書き・空欄の扱い・入力エラー・管理者以外の 403 を確認する。
 */
class StoreTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 作成画面 ----------

    public function test_admin_can_open_create_page(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.meeting-packs.create'))->assertOk();
    }

    public function test_student_and_coach_cannot_open_create_page(): void
    {
        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.meeting-packs.create'))->assertForbidden();
        }
    }

    // ---------- 保存 ----------

    public function test_admin_can_store_pack_as_draft_and_is_redirected_to_show(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $this->validInput());

        $pack = MeetingPack::sole();
        $response->assertRedirect(route('admin.meeting-packs.show', $pack));
        $response->assertSessionHas('success', '面談パックを作成しました。');
        $this->assertSame('お試しパック', $pack->name);
        $this->assertSame('初めての方向け', $pack->description);
        $this->assertSame(3, $pack->meeting_count);
        $this->assertSame(9000, $pack->price);
        $this->assertSame('price_123', $pack->stripe_price_id);
        $this->assertSame(15, $pack->sort_order);
        $this->assertSame(MeetingPackStatus::Draft, $pack->status);
    }

    public function test_status_in_input_is_ignored_and_pack_is_always_draft(): void
    {
        $admin = User::factory()->admin()->create();

        // 開発者ツールなどで status=published を足して送っても、下書きで作られる
        $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $this->validInput(['status' => 'published']));

        $this->assertSame(MeetingPackStatus::Draft, MeetingPack::sole()->status);
    }

    public function test_creator_and_updater_are_the_admin_who_created_it(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $this->validInput());

        $pack = MeetingPack::sole();
        $this->assertSame($admin->id, $pack->created_by_user_id);
        $this->assertSame($admin->id, $pack->updated_by_user_id);
    }

    public function test_empty_optional_fields_are_saved_as_null_and_sort_order_as_zero(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $this->validInput([
            'description' => '',
            'stripe_price_id' => '',
            'sort_order' => '',
        ]));

        $pack = MeetingPack::sole();
        $this->assertNull($pack->description);
        $this->assertNull($pack->stripe_price_id);
        $this->assertSame(0, $pack->sort_order);
    }

    public function test_boundary_values_can_be_saved(): void
    {
        $admin = User::factory()->admin()->create();

        // 下限：面談回数 1・価格 0・並び順 0
        $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $this->validInput([
            'meeting_count' => 1,
            'price' => 0,
            'sort_order' => 0,
        ]))->assertSessionHasNoErrors();

        // 上限：SKU 名 100 文字・説明 2000 文字・面談回数 100・価格 1,000,000・Stripe Price ID 255 文字・並び順 65535
        $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $this->validInput([
            'name' => str_repeat('あ', 100),
            'description' => str_repeat('あ', 2000),
            'meeting_count' => 100,
            'price' => 1000000,
            'stripe_price_id' => str_repeat('a', 255),
            'sort_order' => 65535,
        ]))->assertSessionHasNoErrors();

        $this->assertSame(2, MeetingPack::count());
    }

    // ---------- 入力エラー ----------

    public function test_required_fields_show_japanese_errors(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $this->validInput([
            'name' => '',
            'meeting_count' => '',
            'price' => '',
        ]));

        $response->assertSessionHasErrors([
            'name' => 'SKU 名 を入力してください。',
            'meeting_count' => '面談回数 を入力してください。',
            'price' => '価格 を入力してください。',
        ]);
        $this->assertSame(0, MeetingPack::count());
    }

    public function test_values_over_the_limit_show_japanese_errors(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $this->validInput([
            'name' => str_repeat('あ', 101),
            'description' => str_repeat('あ', 2001),
            'meeting_count' => 101,
            'price' => 1000001,
            'stripe_price_id' => str_repeat('a', 256),
            'sort_order' => 65536,
        ]));

        $response->assertSessionHasErrors([
            'name' => 'SKU 名 は 100 文字以内で入力してください。',
            'description' => '説明 は 2000 文字以内で入力してください。',
            'meeting_count' => '面談回数 は 100 以下の値を指定してください。',
            'price' => '価格 は 1000000 以下の値を指定してください。',
            'stripe_price_id' => 'Stripe Price ID は 255 文字以内で入力してください。',
            'sort_order' => '並び順 は 65535 以下の値を指定してください。',
        ]);
        $this->assertSame(0, MeetingPack::count());
    }

    public function test_values_under_the_limit_show_japanese_errors(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $this->validInput([
            'meeting_count' => 0,
            'price' => -1,
            'sort_order' => -1,
        ]));

        $response->assertSessionHasErrors([
            'meeting_count' => '面談回数 は 1 以上の値を指定してください。',
            'price' => '価格 は 0 以上の値を指定してください。',
            'sort_order' => '並び順 は 0 以上の値を指定してください。',
        ]);
    }

    public function test_non_integer_values_show_japanese_errors(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $this->validInput([
            'meeting_count' => '1.5',
            'price' => '1000.5',
            'sort_order' => 'abc',
        ]));

        $response->assertSessionHasErrors([
            'meeting_count' => '面談回数 は整数で指定してください。',
            'price' => '価格 は整数で指定してください。',
            'sort_order' => '並び順 は整数で指定してください。',
        ]);
    }

    // ---------- 管理者以外 ----------

    public function test_student_and_coach_cannot_store_pack(): void
    {
        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->post(route('admin.meeting-packs.store'), $this->validInput())->assertForbidden();
        }

        $this->assertSame(0, MeetingPack::count());
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->post(route('admin.meeting-packs.store'), $this->validInput())->assertRedirect(route('login'));
        $this->assertSame(0, MeetingPack::count());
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
            'name' => 'お試しパック',
            'description' => '初めての方向け',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_123',
            'sort_order' => 15,
        ], $overrides);
    }
}
