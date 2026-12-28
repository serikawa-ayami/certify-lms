<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 個人学習目標の編集画面(GET /enrollment-goals/{goal}/edit)と更新(PATCH /enrollment-goals/{goal})を検証する Feature テスト。
 */
class UpdateTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 編集画面 ----------

    public function test_owner_can_open_edit_page_with_current_values(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $goal = $this->createGoalFor($student, [
            'title' => '過去問を解く',
            'description' => '間違えた問題を解き直す',
            'target_date' => '2027-01-31',
        ]);

        $this->actingAs($student)->get(route('enrollment-goals.edit', $goal))
            ->assertOk()
            ->assertSee('過去問を解く')
            ->assertSee('間違えた問題を解き直す')
            ->assertSee('2027-01-31');
    }

    // ---------- 更新 ----------

    public function test_owner_can_update_goal(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $goal = $this->createGoalFor($student);

        $response = $this->actingAs($student)->patch(route('enrollment-goals.update', $goal), [
            'title' => '新しい目標',
            'description' => '新しい詳細',
            'target_date' => '2027-02-28',
        ]);

        $response->assertRedirect(route('enrollments.show', $goal->enrollment_id));
        $response->assertSessionHas('success', '目標を更新しました。');
        $goal->refresh();
        $this->assertSame('新しい目標', $goal->title);
        $this->assertSame('新しい詳細', $goal->description);
        $this->assertSame('2027-02-28', $goal->target_date->format('Y-m-d'));
    }

    public function test_description_and_target_date_can_be_cleared(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $goal = $this->createGoalFor($student);

        $this->actingAs($student)->patch(route('enrollment-goals.update', $goal), [
            'title' => '目標',
            'description' => '',
            'target_date' => '',
        ])->assertSessionHasNoErrors();

        $goal->refresh();
        $this->assertNull($goal->description);
        $this->assertNull($goal->target_date);
    }

    public function test_title_of_overdue_goal_can_be_updated(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $yesterday = now()->subDay()->toDateString();
        $goal = $this->createGoalFor($student, ['target_date' => $yesterday]);

        // 期日を過ぎた目標でも、期日はそのままでタイトルだけ直せる
        $this->actingAs($student)->patch(route('enrollment-goals.update', $goal), [
            'title' => '直したタイトル',
            'target_date' => $yesterday,
        ])->assertSessionHasNoErrors();

        $this->assertSame('直したタイトル', $goal->refresh()->title);
    }

    public function test_enrollment_and_achieved_at_are_not_changed(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $goal = $this->createGoalFor($student, ['achieved_at' => '2026-12-01 10:00:00']);
        $enrollmentId = $goal->enrollment_id;

        // 達成済みの目標も編集できる。フォームに余分な値を付けて送っても、受講登録と達成日時は変わらない
        $this->actingAs($student)->patch(route('enrollment-goals.update', $goal), [
            'title' => '直したタイトル',
            'enrollment_id' => Enrollment::factory()->create()->id,
            'achieved_at' => '',
        ]);

        $goal->refresh();
        $this->assertSame('直したタイトル', $goal->title);
        $this->assertSame($enrollmentId, $goal->enrollment_id);
        $this->assertSame('2026-12-01 10:00:00', $goal->achieved_at->format('Y-m-d H:i:s'));
    }

    // ---------- 入力エラー ----------

    public function test_invalid_input_shows_error_messages(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $goal = $this->createGoalFor($student, ['title' => '元の目標']);
        $url = route('enrollment-goals.update', $goal);

        $this->actingAs($student)->patch($url, ['title' => ''])
            ->assertSessionHasErrors(['title' => '目標 を入力してください。']);

        $this->actingAs($student)->patch($url, [
            'title' => str_repeat('あ', 101),
            'description' => str_repeat('あ', 1001),
            'target_date' => '日付ではない文字',
        ])->assertSessionHasErrors([
            'title' => '目標 は 100 文字以内で入力してください。',
            'description' => '詳細 は 1000 文字以内で入力してください。',
            'target_date' => '目標期日 は有効な日付ではありません。',
        ]);

        $this->assertSame('元の目標', $goal->refresh()->title);
    }

    // ---------- 編集できないユーザー ----------

    public function test_other_student_coach_and_admin_cannot_edit_or_update(): void
    {
        $goal = EnrollmentGoal::factory()->create(['title' => '元の目標']);
        $users = [
            User::factory()->student()->inProgress()->create(),
            User::factory()->coach()->inProgress()->create(),
            User::factory()->admin()->inProgress()->create(),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)->get(route('enrollment-goals.edit', $goal))->assertForbidden();
            $this->actingAs($user)->patch(route('enrollment-goals.update', $goal), ['title' => '書き換え'])->assertForbidden();
        }

        $this->assertSame('元の目標', $goal->refresh()->title);
    }

    public function test_graduated_student_cannot_edit_or_update(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $goal = $this->createGoalFor($student, ['title' => '元の目標']);

        $this->actingAs($student)->get(route('enrollment-goals.edit', $goal))->assertForbidden();
        $this->actingAs($student)->patch(route('enrollment-goals.update', $goal), ['title' => '書き換え'])->assertForbidden();

        $this->assertSame('元の目標', $goal->refresh()->title);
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
