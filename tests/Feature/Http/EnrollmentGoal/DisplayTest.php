<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 個人学習目標の表示を検証する Feature テスト。
 * 受講登録詳細(一覧と追加フォーム)・受講中資格(件数)・ダッシュボードの 3 か所を確認する。
 */
class DisplayTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 受講登録詳細 ----------

    public function test_owner_sees_goals_in_display_order_with_action_buttons(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        EnrollmentGoal::factory()->for($enrollment)->achieved()->create(['title' => '達成済みの目標']);
        EnrollmentGoal::factory()->for($enrollment)->withoutTargetDate()->create(['title' => '期日なしの目標']);
        $goal = EnrollmentGoal::factory()->for($enrollment)->create(['title' => '期日ありの目標']);

        $this->actingAs($student)->get(route('enrollments.show', $enrollment))
            ->assertOk()
            ->assertSeeInOrder(['期日ありの目標', '期日なしの目標', '達成済みの目標'])
            ->assertSee('目標を追加')
            ->assertSee(route('enrollment-goals.edit', $goal))
            ->assertSee('この目標を削除しますか？');
    }

    public function test_assigned_coach_and_admin_see_goals_without_action_buttons(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $admin = User::factory()->admin()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
            'unassigned_at' => null,
        ]);
        $enrollment = Enrollment::factory()->for($certification)->learning()->create();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create(['title' => '受講生の目標']);

        foreach ([$coach, $admin] as $user) {
            $this->actingAs($user)->get(route('enrollments.show', $enrollment))
                ->assertOk()
                ->assertSee('受講生の目標')
                ->assertDontSee('目標を追加')
                ->assertDontSee(route('enrollment-goals.edit', $goal))
                ->assertDontSee('この目標を削除しますか？');
        }
    }

    public function test_not_assigned_coach_and_other_student_cannot_see_goals(): void
    {
        $enrollment = Enrollment::factory()->learning()->create();

        foreach ([User::factory()->coach(), User::factory()->student()] as $factory) {
            $this->actingAs($factory->inProgress()->create())
                ->get(route('enrollments.show', $enrollment))
                ->assertForbidden();
        }
    }

    public function test_graduated_student_sees_goals_without_action_buttons(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $enrollment = Enrollment::factory()->for($student)->passed()->create();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create(['title' => '卒業前に書いた目標']);

        // 卒業後も閲覧はできるが、操作はできない
        $this->actingAs($student)->get(route('enrollments.show', $enrollment))
            ->assertOk()
            ->assertSee('卒業前に書いた目標')
            ->assertDontSee('目標を追加')
            ->assertDontSee(route('enrollment-goals.edit', $goal))
            ->assertDontSee('この目標を削除しますか？');
    }

    public function test_add_form_is_hidden_on_cancelled_enrollment(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $enrollment->delete();

        $this->actingAs($student)->get(route('enrollments.show', $enrollment))
            ->assertOk()
            ->assertDontSee('目標を追加');
    }

    // ---------- 受講中資格 ----------

    public function test_enrollment_index_counts_achieved_and_not_achieved_goals(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        EnrollmentGoal::factory()->count(2)->for($enrollment)->create();
        EnrollmentGoal::factory()->for($enrollment)->achieved()->create();

        // 件数は達成済みも含めて数える
        $this->actingAs($student)->get(route('enrollments.index'))
            ->assertOk()
            ->assertViewHas('enrollments', fn ($enrollments) => $enrollments->sole()->goals_count === 3);
    }

    // ---------- ダッシュボード ----------

    public function test_dashboard_shows_only_own_goals(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        EnrollmentGoal::factory()->for($enrollment)->create(['title' => '自分の目標']);
        EnrollmentGoal::factory()->create(['title' => '他の受講生の目標']);

        $this->actingAs($student)->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('自分の目標')
            ->assertDontSee('他の受講生の目標');
    }
}
