<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * プラン管理の詳細（GET /admin/plans/{plan}）を検証する Feature テスト。
 * 表示内容・受講者一覧（出す人と並び順）・見られるユーザー・存在しないプランの 404 を確認する。
 */
class ShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_plan_with_creator_and_updater(): void
    {
        $admin = User::factory()->admin()->create();
        $creator = User::factory()->admin()->create(['name' => '作成した管理者']);
        $updater = User::factory()->admin()->create(['name' => '更新した管理者']);
        $plan = Plan::factory()->create([
            'name' => '3 ヶ月プラン',
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $updater->id,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.plans.show', $plan));

        $response->assertOk();
        $response->assertSee('3 ヶ月プラン');
        $response->assertSee('作成した管理者');
        $response->assertSee('更新した管理者');
        $response->assertSee('このプランを受講中のユーザーはまだいません。');
    }

    public function test_admin_can_view_plan_in_every_status(): void
    {
        $admin = User::factory()->admin()->create();

        foreach ([Plan::factory()->draft(), Plan::factory()->published(), Plan::factory()->archived()] as $factory) {
            $this->actingAs($admin)->get(route('admin.plans.show', $factory->create()))->assertOk();
        }
    }

    public function test_user_list_includes_only_invited_and_in_progress_students(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->create();
        $invited = User::factory()->student()->invited()->withPlan($plan)->create(['email' => 'invited@example.com']);
        $inProgress = User::factory()->student()->inProgress()->withPlan($plan)->create(['email' => 'in-progress@example.com']);
        // 卒業・退会した人は、受講者一覧に出さない
        User::factory()->student()->graduated()->withPlan($plan)->create(['email' => 'graduated@example.com']);
        User::factory()->student()->withdrawn()->withPlan($plan)->create(['email' => 'withdrawn@example.com']);

        $response = $this->actingAs($admin)->get(route('admin.plans.show', $plan));

        $response->assertOk();
        $users = $response->viewData('plan')->users;
        $this->assertEqualsCanonicalizing([$invited->id, $inProgress->id], $users->pluck('id')->all());
        $response->assertSee('in-progress@example.com');
        $response->assertSee('invited@example.com');
        $response->assertDontSee('graduated@example.com');
        $response->assertDontSee('withdrawn@example.com');
    }

    public function test_user_list_is_ordered_in_progress_first_then_invited_and_newest_first(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->create();
        $invitedNew = User::factory()->student()->invited()->withPlan($plan)->create(['created_at' => now()]);
        $inProgressOld = User::factory()->student()->inProgress()->withPlan($plan)->create(['created_at' => now()->subDays(2)]);
        $invitedOld = User::factory()->student()->invited()->withPlan($plan)->create(['created_at' => now()->subDays(3)]);
        $inProgressNew = User::factory()->student()->inProgress()->withPlan($plan)->create(['created_at' => now()->subDay()]);

        $response = $this->actingAs($admin)->get(route('admin.plans.show', $plan));

        // 受講中 → 招待中 の順。同じ状態の中では新しい順
        $this->assertSame(
            [$inProgressNew->id, $inProgressOld->id, $invitedNew->id, $invitedOld->id],
            $response->viewData('plan')->users->pluck('id')->all()
        );
    }

    public function test_student_and_coach_cannot_view_plan(): void
    {
        $plan = Plan::factory()->published()->create();

        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.plans.show', $plan))->assertForbidden();
        }
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $plan = Plan::factory()->create();

        $this->get(route('admin.plans.show', $plan))->assertRedirect(route('login'));
    }

    public function test_unknown_plan_returns_404(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.plans.show', (string) Str::ulid()))->assertNotFound();
    }
}
