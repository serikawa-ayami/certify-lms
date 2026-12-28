<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 個人学習目標の追加(POST /enrollments/{enrollment}/goals)を検証する Feature テスト。
 * 保存される内容・移動先とメッセージ・入力エラー・追加できないユーザーを確認する。
 */
class StoreTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 保存 ----------

    public function test_student_can_add_goal_to_own_enrollment(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();

        $response = $this->actingAs($student)->post(route('enrollments.goals.store', $enrollment), [
            'title' => '過去問を5年分解く',
            'description' => '間違えた問題は解き直す',
            'target_date' => '2027-01-31',
        ]);

        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', '目標を追加しました。');
        $goal = EnrollmentGoal::query()->sole();
        $this->assertSame($enrollment->id, $goal->enrollment_id);
        $this->assertSame('過去問を5年分解く', $goal->title);
        $this->assertSame('間違えた問題は解き直す', $goal->description);
        $this->assertSame('2027-01-31', $goal->target_date->format('Y-m-d'));
        // 追加した目標は「未達成」から始まる
        $this->assertFalse($goal->isAchieved());
    }

    public function test_description_and_target_date_can_be_empty(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();

        $this->actingAs($student)->post(route('enrollments.goals.store', $enrollment), [
            'title' => '毎日教材を読む',
            'description' => '',
            'target_date' => '',
        ])->assertSessionHasNoErrors();

        $goal = EnrollmentGoal::query()->sole();
        $this->assertNull($goal->description);
        $this->assertNull($goal->target_date);
    }

    public function test_past_target_date_is_allowed(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $yesterday = now()->subDay()->toDateString();

        $this->actingAs($student)->post(route('enrollments.goals.store', $enrollment), [
            'title' => '参考書を1周する',
            'target_date' => $yesterday,
        ])->assertSessionHasNoErrors();

        $this->assertSame($yesterday, EnrollmentGoal::query()->sole()->target_date->toDateString());
    }

    public function test_enrollment_and_achieved_at_in_form_are_ignored(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $othersEnrollment = Enrollment::factory()->learning()->create();

        // フォームに他人の受講登録の id や達成日時を付けて送っても使われない
        $this->actingAs($student)->post(route('enrollments.goals.store', $enrollment), [
            'title' => '過去問を解く',
            'enrollment_id' => $othersEnrollment->id,
            'achieved_at' => now()->toDateTimeString(),
        ]);

        $goal = EnrollmentGoal::query()->sole();
        $this->assertSame($enrollment->id, $goal->enrollment_id);
        $this->assertNull($goal->achieved_at);
    }

    // ---------- 入力エラー ----------

    public function test_max_length_is_allowed(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();

        $this->actingAs($student)->post(route('enrollments.goals.store', $enrollment), [
            'title' => str_repeat('あ', 100),
            'description' => str_repeat('あ', 1000),
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, EnrollmentGoal::query()->count());
    }

    public function test_invalid_input_shows_error_messages(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $url = route('enrollments.goals.store', $enrollment);

        $this->actingAs($student)->post($url, ['title' => ''])
            ->assertSessionHasErrors(['title' => '目標 を入力してください。']);

        $this->actingAs($student)->post($url, [
            'title' => str_repeat('あ', 101),
            'description' => str_repeat('あ', 1001),
            'target_date' => '日付ではない文字',
        ])->assertSessionHasErrors([
            'title' => '目標 は 100 文字以内で入力してください。',
            'description' => '詳細 は 1000 文字以内で入力してください。',
            'target_date' => '目標期日 は有効な日付ではありません。',
        ]);

        $this->assertSame(0, EnrollmentGoal::query()->count());
    }

    // ---------- 追加できないユーザー ----------

    public function test_other_student_coach_and_admin_cannot_add_goal(): void
    {
        $enrollment = Enrollment::factory()->learning()->create();
        $users = [
            User::factory()->student()->inProgress()->create(),
            User::factory()->coach()->inProgress()->create(),
            User::factory()->admin()->inProgress()->create(),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)
                ->post(route('enrollments.goals.store', $enrollment), ['title' => '他人が書いた目標'])
                ->assertForbidden();
        }

        $this->assertSame(0, EnrollmentGoal::query()->count());
    }

    public function test_graduated_student_cannot_add_goal(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $enrollment = Enrollment::factory()->for($student)->passed()->create();

        $this->actingAs($student)
            ->post(route('enrollments.goals.store', $enrollment), ['title' => '卒業後の目標'])
            ->assertForbidden();

        $this->assertSame(0, EnrollmentGoal::query()->count());
    }

    public function test_cannot_add_goal_to_cancelled_enrollment(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $enrollment->delete();

        // 解除(論理削除)した受講登録は、追加の URL では見つからない扱いになる
        $this->actingAs($student)
            ->post(route('enrollments.goals.store', $enrollment), ['title' => '解除後の目標'])
            ->assertNotFound();

        $this->assertSame(0, EnrollmentGoal::query()->count());
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $enrollment = Enrollment::factory()->learning()->create();

        $this->post(route('enrollments.goals.store', $enrollment), ['title' => '目標'])
            ->assertRedirect(route('login'));
    }
}
