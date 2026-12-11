<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Plan;
use App\Models\User;
use App\Policies\PlanPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * プラン管理の認可（表①：ロール別）のテスト。
 * 管理者はすべての操作ができ、受講生・コーチはすべての操作ができないことを確かめる。
 */
class PlanPolicyTest extends TestCase
{
    use RefreshDatabase;

    /** 管理者は、下書き・公開中・アーカイブのどの状態のプランでも、すべての操作が許可される */
    public function test_admin_can_perform_all_plan_operations_in_any_status(): void
    {
        $admin = User::factory()->admin()->create();
        $policy = new PlanPolicy;

        $this->assertTrue($policy->viewAny($admin));
        $this->assertTrue($policy->create($admin));

        $plans = [
            Plan::factory()->draft()->create(),
            Plan::factory()->published()->create(),
            Plan::factory()->archived()->create(),
        ];

        foreach ($plans as $plan) {
            $this->assertTrue($policy->view($admin, $plan));
            $this->assertTrue($policy->update($admin, $plan));
            $this->assertTrue($policy->delete($admin, $plan));
            $this->assertTrue($policy->publish($admin, $plan));
            $this->assertTrue($policy->archive($admin, $plan));
            $this->assertTrue($policy->unarchive($admin, $plan));
        }
    }

    /** 受講者がいるプランの削除も、Policy では許可する（削除できるかの判断は Action で 409 にするため） */
    public function test_admin_delete_of_plan_with_students_is_not_blocked_by_policy(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();
        User::factory()->student()->create(['plan_id' => $plan->id]);

        $this->assertTrue((new PlanPolicy)->delete($admin, $plan));
    }

    /** 受講生・コーチは、プラン管理のすべての操作が拒否される */
    public function test_coach_and_student_cannot_perform_any_plan_operation(): void
    {
        $coach = User::factory()->coach()->create();
        $student = User::factory()->student()->create();
        $plan = Plan::factory()->published()->create();
        $policy = new PlanPolicy;

        foreach ([$coach, $student] as $user) {
            $this->assertFalse($policy->viewAny($user));
            $this->assertFalse($policy->view($user, $plan));
            $this->assertFalse($policy->create($user));
            $this->assertFalse($policy->update($user, $plan));
            $this->assertFalse($policy->delete($user, $plan));
            $this->assertFalse($policy->publish($user, $plan));
            $this->assertFalse($policy->archive($user, $plan));
            $this->assertFalse($policy->unarchive($user, $plan));
        }
    }

    /** 画面の @can（$user->can）から呼んだときに、PlanPolicy のルールが使われることを確かめる */
    public function test_can_check_uses_plan_policy(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();
        $plan = Plan::factory()->draft()->create();

        $this->assertTrue($admin->can('update', $plan));
        $this->assertFalse($student->can('update', $plan));
    }
}
