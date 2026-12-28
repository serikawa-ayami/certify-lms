<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use App\Policies\EnrollmentGoalPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 個人学習目標の認可(誰が操作できるか)を検証する Unit テスト。
 */
class EnrollmentGoalPolicyTest extends TestCase
{
    use RefreshDatabase;

    /** 目標 1 件に対する操作(編集 / 削除 / 達成 / 達成解除)。認可の条件はすべて同じ */
    private const GOAL_ABILITIES = ['update', 'delete', 'markAchieved', 'unmarkAchieved'];

    public function test_owner_student_can_create_regardless_of_enrollment_status(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $learning = Enrollment::factory()->for($student)->learning()->create();
        $passed = Enrollment::factory()->for($student)->passed()->create();
        $failed = Enrollment::factory()->for($student)->failed()->create();

        $policy = new EnrollmentGoalPolicy;
        $this->assertTrue($policy->create($student, $learning));
        // 合格後の復習・学習中止からの再開の目標も書ける
        $this->assertTrue($policy->create($student, $passed));
        $this->assertTrue($policy->create($student, $failed));
    }

    public function test_other_student_coach_and_admin_cannot_create(): void
    {
        $enrollment = Enrollment::factory()->learning()->create();

        $policy = new EnrollmentGoalPolicy;
        $this->assertFalse($policy->create(User::factory()->student()->inProgress()->create(), $enrollment));
        $this->assertFalse($policy->create(User::factory()->coach()->inProgress()->create(), $enrollment));
        $this->assertFalse($policy->create(User::factory()->admin()->inProgress()->create(), $enrollment));
    }

    public function test_graduated_student_cannot_create(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $enrollment = Enrollment::factory()->for($student)->passed()->create();

        $this->assertFalse((new EnrollmentGoalPolicy)->create($student, $enrollment));
    }

    public function test_cannot_create_for_cancelled_enrollment(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        // 受講登録の解除は論理削除
        $enrollment->delete();

        $this->assertFalse((new EnrollmentGoalPolicy)->create($student, $enrollment));
    }

    public function test_only_owner_student_can_operate_goal(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $goal = EnrollmentGoal::factory()->for(Enrollment::factory()->for($student)->learning())->create();
        $others = [
            User::factory()->student()->inProgress()->create(),
            User::factory()->coach()->inProgress()->create(),
            User::factory()->admin()->inProgress()->create(),
        ];

        $policy = new EnrollmentGoalPolicy;
        foreach (self::GOAL_ABILITIES as $ability) {
            $this->assertTrue($policy->{$ability}($student, $goal), "本人は {$ability} できるはず");
            foreach ($others as $other) {
                $this->assertFalse($policy->{$ability}($other, $goal), "本人以外は {$ability} できないはず");
            }
        }
    }

    public function test_cannot_operate_goal_of_cancelled_enrollment(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create();
        $enrollment->delete();

        // 解除した受講登録は、目標からたどると null になる。エラーにならず「許可しない」になる
        $policy = new EnrollmentGoalPolicy;
        foreach (self::GOAL_ABILITIES as $ability) {
            $this->assertFalse($policy->{$ability}($student, $goal->fresh()), "解除後は {$ability} できないはず");
        }
    }
}
