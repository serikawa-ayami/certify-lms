<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 受講登録詳細で、個人学習目標の件数による N+1 が起きないことを検証する Feature テスト。
 */
class ShowQueryCountTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_query_count_does_not_grow_with_goal_count(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        EnrollmentGoal::factory()->for($enrollment)->create();

        $baseline = $this->countQueriesForShow($student, $enrollment);
        EnrollmentGoal::factory()->count(9)->for($enrollment)->create();
        $scaled = $this->countQueriesForShow($student, $enrollment);

        $this->assertSame(
            $baseline,
            $scaled,
            "目標の数だけクエリが増えている(1 件 {$baseline} → 10 件 {$scaled})。ShowAction で目標に受講登録を持たせているか確認",
        );
    }

    private function countQueriesForShow(User $student, Enrollment $enrollment): int
    {
        // 前の計測で読み込んだデータが残っていると回数が減って見えるため、毎回 DB から取り直したユーザーで測る
        $student = $student->fresh();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($student)->get(route('enrollments.show', $enrollment))->assertOk();

        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
