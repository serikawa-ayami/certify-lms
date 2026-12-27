<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;

/**
 * 受講登録に個人学習目標を追加するユースケース。追加した目標は「未達成」から始まる。
 *
 * どの受講登録の目標か(enrollment_id)は URL の受講登録にする。フォームの値は使わない
 * (他人の受講登録に目標を追加できないようにするため)。
 */
final class StoreAction
{
    /**
     * @param array{title: string, description?: ?string, target_date?: ?string} $validated
     */
    public function __invoke(Enrollment $enrollment, array $validated): EnrollmentGoal
    {
        // goals() から作ると、enrollment_id にこの受講登録の id が自動で入る
        return $enrollment->goals()->create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'target_date' => $validated['target_date'] ?? null,
        ]);
    }
}
