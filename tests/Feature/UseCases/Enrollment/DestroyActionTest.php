<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Enrollment;

use App\Exceptions\Enrollment\EnrollmentInvalidTransitionException;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use App\UseCases\Enrollment\DestroyAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * 受講登録の解除(DestroyAction)で、個人学習目標も一緒に削除されることを検証する Feature テスト。
 */
class DestroyActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_goals_are_deleted_together_with_enrollment(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $notAchieved = EnrollmentGoal::factory()->for($enrollment)->create();
        $achieved = EnrollmentGoal::factory()->for($enrollment)->achieved()->create();

        app(DestroyAction::class)($enrollment);

        // 受講登録は論理削除(行は残る)、目標は物理削除(行ごと消える)
        $this->assertSoftDeleted('enrollments', ['id' => $enrollment->id]);
        $this->assertDatabaseMissing('enrollment_goals', ['id' => $notAchieved->id]);
        $this->assertDatabaseMissing('enrollment_goals', ['id' => $achieved->id]);
    }

    public function test_goals_of_other_enrollments_are_not_deleted(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        // 同じ受講生の別の資格の目標と、他の受講生の目標
        $goalOfAnotherCertification = EnrollmentGoal::factory()
            ->for(Enrollment::factory()->for($student)->learning())
            ->create();
        $goalOfOtherStudent = EnrollmentGoal::factory()->create();

        app(DestroyAction::class)($enrollment);

        $this->assertDatabaseHas('enrollment_goals', ['id' => $goalOfAnotherCertification->id]);
        $this->assertDatabaseHas('enrollment_goals', ['id' => $goalOfOtherStudent->id]);
    }

    public function test_goals_remain_when_enrollment_cannot_be_cancelled(): void
    {
        // 合格した受講登録は解除できない
        $enrollment = Enrollment::factory()->passed()->create();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create();

        try {
            app(DestroyAction::class)($enrollment);
            $this->fail('合格した受講登録は解除できないはず');
        } catch (EnrollmentInvalidTransitionException) {
            $this->assertDatabaseHas('enrollment_goals', ['id' => $goal->id]);
        }
    }

    public function test_goals_are_restored_when_cancellation_fails_halfway(): void
    {
        $enrollment = Enrollment::factory()->learning()->create();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create();
        // 目標を削除したあと、受講登録を削除するところでエラーが起きた場面を作る
        Enrollment::deleting(fn () => throw new RuntimeException('テスト用のエラー'));

        try {
            app(DestroyAction::class)($enrollment);
            $this->fail('エラーが起きるはず');
        } catch (RuntimeException) {
            // トランザクションで元に戻り、受講登録も目標も残る
            $this->assertNotSoftDeleted('enrollments', ['id' => $enrollment->id]);
            $this->assertDatabaseHas('enrollment_goals', ['id' => $goal->id]);
        }
    }
}
