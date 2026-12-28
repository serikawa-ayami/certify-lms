<?php

declare(strict_types=1);

namespace App\UseCases\Enrollment;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;

/**
 * Enrollment 詳細取得 Action。受講生 / コーチ / admin 共通(認可は Controller の Policy で済ませる前提)。
 *
 * 詳細ビューで必要な coaches / 修了証 / 最新の状態遷移ログ / 個人学習目標を eager load する。
 */
final class ShowAction
{
    public function __invoke(Enrollment $enrollment): Enrollment
    {
        $enrollment->loadMissing([
            'certification.category',
            'certification.coaches',
            'certificate',
            'latestStatusLog.changedBy',
            // 画面は受け取った順に表示するだけなので、ここで表示順(未達成が先 → 期日が近い順)に並べておく
            'goals' => fn ($query) => $query->displayOrder(),
        ]);

        // 画面は目標ごとに「操作してよいか」を確認し、そのたびに目標の受講登録を見る(EnrollmentGoalPolicy)。
        // 目標はすべてこの受講登録のものなので、先に持たせておき、目標の数だけ DB に取りに行くのを防ぐ(N+1 対策)
        $enrollment->goals->each(
            fn (EnrollmentGoal $goal) => $goal->setRelation('enrollment', $enrollment),
        );

        return $enrollment;
    }
}
