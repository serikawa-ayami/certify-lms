<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * EnrollmentGoal モデルのリレーション・Cast・達成の判定・並び順・削除時の動きを検証する Unit テスト。
 */
class EnrollmentGoalTest extends TestCase
{
    use RefreshDatabase;

    // ---------- リレーション ----------

    public function test_enrollment_relation_returns_owner_enrollment(): void
    {
        $enrollment = Enrollment::factory()->learning()->create();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create();

        $this->assertTrue($goal->enrollment->is($enrollment));
    }

    public function test_enrollment_goals_relation_returns_only_its_own_goals(): void
    {
        $enrollment = Enrollment::factory()->learning()->create();
        EnrollmentGoal::factory()->count(2)->for($enrollment)->create();
        // 別の受講登録の目標は含まれない
        EnrollmentGoal::factory()->create();

        $this->assertCount(2, $enrollment->goals);
    }

    // ---------- Cast ----------

    public function test_target_date_and_achieved_at_are_cast_to_date_objects(): void
    {
        $goal = EnrollmentGoal::factory()->create([
            'target_date' => '2027-01-31',
            'achieved_at' => '2027-01-20 10:30:00',
        ])->fresh();

        // 画面で ->format() を使えるよう、文字列ではなく日付として取り出せる
        $this->assertInstanceOf(CarbonInterface::class, $goal->target_date);
        $this->assertInstanceOf(CarbonInterface::class, $goal->achieved_at);
        $this->assertSame('2027-01-31', $goal->target_date->format('Y-m-d'));
        $this->assertSame('2027-01-20 10:30:00', $goal->achieved_at->format('Y-m-d H:i:s'));
    }

    // ---------- 達成の判定 ----------

    public function test_is_achieved_returns_true_only_when_achieved_at_exists(): void
    {
        $achieved = EnrollmentGoal::factory()->achieved()->create();
        $notAchieved = EnrollmentGoal::factory()->create();

        $this->assertTrue($achieved->isAchieved());
        $this->assertFalse($notAchieved->isAchieved());
    }

    // ---------- 並び順 ----------

    public function test_display_order_sorts_goals_by_all_rules(): void
    {
        $enrollment = Enrollment::factory()->learning()->create();
        $today = now()->startOfDay();

        // 作った順のままでは正解にならないよう、わざとばらばらの順番で作る
        $goals = [
            // [タイトル, 目標期日, 達成済みか, 作成日時]
            ['達成済み・期日なし', null, true, $today->copy()->subDays(1)],
            ['達成済み・期日が遠い', $today->copy()->addDays(7), true, $today->copy()->subDays(2)],
            ['未達成・期日なし', null, false, $today->copy()->subDays(3)],
            ['未達成・期日が遠い・先に作成', $today->copy()->addDays(10), false, $today->copy()->subDays(9)],
            ['達成済み・期日が近い', $today->copy()->subDays(20), true, $today->copy()->subDays(8)],
            ['未達成・期日が遠い・後に作成', $today->copy()->addDays(10), false, $today->copy()->subDays(4)],
            ['未達成・期日が近い', $today->copy()->addDays(3), false, $today->copy()->subDays(7)],
        ];

        foreach ($goals as [$title, $targetDate, $isAchieved, $createdAt]) {
            EnrollmentGoal::factory()->for($enrollment)->create([
                'title' => $title,
                'target_date' => $targetDate?->toDateString(),
                'achieved_at' => $isAchieved ? $today : null,
                'created_at' => $createdAt,
            ]);
        }

        $this->assertSame([
            '未達成・期日が近い',
            '未達成・期日が遠い・後に作成',
            '未達成・期日が遠い・先に作成',
            '未達成・期日なし',
            '達成済み・期日が近い',
            '達成済み・期日が遠い',
            '達成済み・期日なし',
        ], $enrollment->goals()->displayOrder()->pluck('title')->all());
    }

    // ---------- 削除 ----------

    public function test_goals_are_deleted_when_enrollment_row_is_physically_deleted(): void
    {
        $enrollment = Enrollment::factory()->learning()->create();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create();

        // forceDelete は論理削除ではなく、行そのものを消す
        $enrollment->forceDelete();

        $this->assertDatabaseMissing('enrollment_goals', ['id' => $goal->id]);
    }
}
