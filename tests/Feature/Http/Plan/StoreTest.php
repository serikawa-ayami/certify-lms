<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Enums\PlanStatus;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * プランの新規作成（GET /admin/plans/create・POST /admin/plans）を検証する Feature テスト。
 * 作成画面・保存の結果・状態は必ず下書き・空欄の扱い・境界値・入力エラー・管理者以外の 403 を確認する。
 */
class StoreTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 作成画面 ----------

    public function test_admin_can_open_create_page(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.plans.create'))->assertOk();
    }

    public function test_student_and_coach_cannot_open_create_page(): void
    {
        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.plans.create'))->assertForbidden();
        }
    }

    // ---------- 保存 ----------

    public function test_admin_can_store_plan_as_draft_and_is_redirected_to_show(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.plans.store'), $this->validInput());

        $plan = Plan::sole();
        $response->assertRedirect(route('admin.plans.show', $plan));
        $response->assertSessionHas('success', 'プランを作成しました。');
        $this->assertSame('3 ヶ月プラン', $plan->name);
        $this->assertSame('初めての方向け', $plan->description);
        $this->assertSame(90, $plan->duration_days);
        $this->assertSame(12, $plan->default_meeting_quota);
        $this->assertSame(15, $plan->sort_order);
        $this->assertSame(PlanStatus::Draft, $plan->status);
    }

    public function test_status_in_input_is_ignored_and_plan_is_always_draft(): void
    {
        $admin = User::factory()->admin()->create();

        // 開発者ツールなどで status=published を足して送っても、下書きで作られる
        $this->actingAs($admin)->post(route('admin.plans.store'), $this->validInput(['status' => 'published']));

        $this->assertSame(PlanStatus::Draft, Plan::sole()->status);
    }

    public function test_creator_and_updater_are_the_admin_who_created_it(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.plans.store'), $this->validInput());

        $plan = Plan::sole();
        $this->assertSame($admin->id, $plan->created_by_user_id);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
    }

    public function test_empty_description_is_saved_as_null_and_sort_order_as_zero(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.plans.store'), $this->validInput([
            'description' => '',
            'sort_order' => '',
        ]));

        $plan = Plan::sole();
        $this->assertNull($plan->description);
        $this->assertSame(0, $plan->sort_order);
    }

    public function test_boundary_values_can_be_saved(): void
    {
        $admin = User::factory()->admin()->create();

        // 下限：受講期間 1 日・面談回数 0 回（面談なしのプラン）・並び順 0
        $this->actingAs($admin)->post(route('admin.plans.store'), $this->validInput([
            'duration_days' => 1,
            'default_meeting_quota' => 0,
            'sort_order' => 0,
        ]))->assertSessionHasNoErrors();

        // 上限：プラン名 100 文字・説明 2000 文字・受講期間 3650 日・面談回数 1000 回・並び順 65535
        $this->actingAs($admin)->post(route('admin.plans.store'), $this->validInput([
            'name' => str_repeat('あ', 100),
            'description' => str_repeat('あ', 2000),
            'duration_days' => 3650,
            'default_meeting_quota' => 1000,
            'sort_order' => 65535,
        ]))->assertSessionHasNoErrors();

        $this->assertSame(2, Plan::count());
    }

    // ---------- 入力エラー ----------

    public function test_required_fields_show_japanese_errors(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.plans.store'), $this->validInput([
            'name' => '',
            'duration_days' => '',
            'default_meeting_quota' => '',
        ]));

        $response->assertSessionHasErrors([
            'name' => 'プラン名 を入力してください。',
            'duration_days' => '受講期間 を入力してください。',
            'default_meeting_quota' => '初期付与面談回数 を入力してください。',
        ]);
        $this->assertSame(0, Plan::count());
    }

    public function test_values_over_the_limit_show_japanese_errors(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.plans.store'), $this->validInput([
            'name' => str_repeat('あ', 101),
            'description' => str_repeat('あ', 2001),
            'duration_days' => 3651,
            'default_meeting_quota' => 1001,
            'sort_order' => 65536,
        ]));

        $response->assertSessionHasErrors([
            'name' => 'プラン名 は 100 文字以内で入力してください。',
            'description' => '説明 は 2000 文字以内で入力してください。',
            'duration_days' => '受講期間 は 3650 以下の値を指定してください。',
            'default_meeting_quota' => '初期付与面談回数 は 1000 以下の値を指定してください。',
            'sort_order' => '並び順 は 65535 以下の値を指定してください。',
        ]);
        $this->assertSame(0, Plan::count());
    }

    public function test_values_under_the_limit_show_japanese_errors(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.plans.store'), $this->validInput([
            'duration_days' => 0,
            'default_meeting_quota' => -1,
            'sort_order' => -1,
        ]));

        $response->assertSessionHasErrors([
            'duration_days' => '受講期間 は 1 以上の値を指定してください。',
            'default_meeting_quota' => '初期付与面談回数 は 0 以上の値を指定してください。',
            'sort_order' => '並び順 は 0 以上の値を指定してください。',
        ]);
    }

    public function test_non_integer_values_show_japanese_errors(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.plans.store'), $this->validInput([
            'duration_days' => '30.5',
            'default_meeting_quota' => 'abc',
            'sort_order' => '1.5',
        ]));

        $response->assertSessionHasErrors([
            'duration_days' => '受講期間 は整数で指定してください。',
            'default_meeting_quota' => '初期付与面談回数 は整数で指定してください。',
            'sort_order' => '並び順 は整数で指定してください。',
        ]);
    }

    // ---------- 管理者以外 ----------

    public function test_student_and_coach_cannot_store_plan(): void
    {
        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->post(route('admin.plans.store'), $this->validInput())->assertForbidden();
        }

        $this->assertSame(0, Plan::count());
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->post(route('admin.plans.store'), $this->validInput())->assertRedirect(route('login'));
        $this->assertSame(0, Plan::count());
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
            'name' => '3 ヶ月プラン',
            'description' => '初めての方向け',
            'duration_days' => 90,
            'default_meeting_quota' => 12,
            'sort_order' => 15,
        ], $overrides);
    }
}
