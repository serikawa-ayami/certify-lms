<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 個人学習目標の達成(POST /enrollment-goals/{goal}/achieve)と
 * 達成解除(DELETE /enrollment-goals/{goal}/achieve)を検証する Feature テスト。
 */
class AchieveTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 達成 ----------

    public function test_owner_can_mark_goal_as_achieved(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $goal = $this->createGoalFor($student);
        $this->travelTo(Carbon::parse('2027-01-10 09:00:00'));

        $response = $this->actingAs($student)->post(route('enrollment-goals.markAchieved', $goal));

        $response->assertRedirect(route('enrollments.show', $goal->enrollment_id));
        $response->assertSessionHas('success', '目標を達成にしました。');
        $this->assertSame('2027-01-10 09:00:00', $goal->refresh()->achieved_at->format('Y-m-d H:i:s'));
    }

    public function test_first_achieved_at_is_kept_when_marked_twice(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $goal = $this->createGoalFor($student);

        $this->travelTo(Carbon::parse('2027-01-10 09:00:00'));
        $this->actingAs($student)->post(route('enrollment-goals.markAchieved', $goal));

        // 続けて送ると同じ秒になり、上書きされても気づけない。時刻を 1 時間進めてから 2 回目を送る
        $this->travelTo(Carbon::parse('2027-01-10 10:00:00'));
        $this->actingAs($student)->post(route('enrollment-goals.markAchieved', $goal))
            ->assertRedirect(route('enrollments.show', $goal->enrollment_id));

        $this->assertSame('2027-01-10 09:00:00', $goal->refresh()->achieved_at->format('Y-m-d H:i:s'));
    }

    // ---------- 達成解除 ----------

    public function test_owner_can_unmark_achieved_goal(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $goal = $this->createGoalFor($student, ['achieved_at' => now()]);

        $response = $this->actingAs($student)->delete(route('enrollment-goals.unmarkAchieved', $goal));

        $response->assertRedirect(route('enrollments.show', $goal->enrollment_id));
        $response->assertSessionHas('success', '目標を未達成に戻しました。');
        // 目標は消えず、達成日時だけが空に戻る
        $this->assertNull($goal->refresh()->achieved_at);
    }

    // ---------- 画面のボタン ----------

    public function test_button_switches_by_achieved_state(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $goal = $this->createGoalFor($student);
        $showUrl = route('enrollments.show', $goal->enrollment_id);

        // 達成と達成解除は URL が同じなので、「未達成」ボタンの文字があるかどうかで見分ける
        $this->actingAs($student)->get($showUrl)
            ->assertSee(route('enrollment-goals.markAchieved', $goal))
            ->assertDontSee('未達成');

        $goal->update(['achieved_at' => now()]);

        $this->actingAs($student)->get($showUrl)->assertSee('未達成');
    }

    // ---------- 操作できないユーザー ----------

    public function test_other_student_coach_and_admin_cannot_change_achieved_state(): void
    {
        $notAchieved = EnrollmentGoal::factory()->create();
        $achieved = EnrollmentGoal::factory()->achieved()->create();
        $users = [
            User::factory()->student()->inProgress()->create(),
            User::factory()->coach()->inProgress()->create(),
            User::factory()->admin()->inProgress()->create(),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)->post(route('enrollment-goals.markAchieved', $notAchieved))->assertForbidden();
            $this->actingAs($user)->delete(route('enrollment-goals.unmarkAchieved', $achieved))->assertForbidden();
        }

        $this->assertFalse($notAchieved->refresh()->isAchieved());
        $this->assertTrue($achieved->refresh()->isAchieved());
    }

    public function test_graduated_student_cannot_change_achieved_state(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $notAchieved = $this->createGoalFor($student);
        $achieved = $this->createGoalFor($student, ['achieved_at' => now()]);

        $this->actingAs($student)->post(route('enrollment-goals.markAchieved', $notAchieved))->assertForbidden();
        $this->actingAs($student)->delete(route('enrollment-goals.unmarkAchieved', $achieved))->assertForbidden();

        $this->assertFalse($notAchieved->refresh()->isAchieved());
        $this->assertTrue($achieved->refresh()->isAchieved());
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createGoalFor(User $student, array $attributes = []): EnrollmentGoal
    {
        return EnrollmentGoal::factory()
            ->for(Enrollment::factory()->for($student)->learning())
            ->create($attributes);
    }
}
