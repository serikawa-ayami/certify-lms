<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 個人学習目標の削除(DELETE /enrollment-goals/{goal})を検証する Feature テスト。
 */
class DestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_delete_only_selected_goal(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create();
        $otherGoal = EnrollmentGoal::factory()->for($enrollment)->create();

        $response = $this->actingAs($student)->delete(route('enrollment-goals.destroy', $goal));

        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', '目標を削除しました。');
        // 物理削除なので、行そのものがなくなる。選んでいない目標は残る
        $this->assertDatabaseMissing('enrollment_goals', ['id' => $goal->id]);
        $this->assertDatabaseHas('enrollment_goals', ['id' => $otherGoal->id]);
    }

    public function test_achieved_goal_can_be_deleted(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $goal = EnrollmentGoal::factory()->achieved()
            ->for(Enrollment::factory()->for($student)->learning())
            ->create();

        $this->actingAs($student)->delete(route('enrollment-goals.destroy', $goal))->assertRedirect();

        $this->assertDatabaseMissing('enrollment_goals', ['id' => $goal->id]);
    }

    public function test_other_student_coach_and_admin_cannot_delete(): void
    {
        $goal = EnrollmentGoal::factory()->create();
        $users = [
            User::factory()->student()->inProgress()->create(),
            User::factory()->coach()->inProgress()->create(),
            User::factory()->admin()->inProgress()->create(),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)->delete(route('enrollment-goals.destroy', $goal))->assertForbidden();
        }

        $this->assertDatabaseHas('enrollment_goals', ['id' => $goal->id]);
    }

    public function test_graduated_student_cannot_delete(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $goal = EnrollmentGoal::factory()
            ->for(Enrollment::factory()->for($student)->passed())
            ->create();

        $this->actingAs($student)->delete(route('enrollment-goals.destroy', $goal))->assertForbidden();

        $this->assertDatabaseHas('enrollment_goals', ['id' => $goal->id]);
    }
}
