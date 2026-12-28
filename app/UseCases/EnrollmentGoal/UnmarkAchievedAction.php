<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\EnrollmentGoal;

/**
 * 個人学習目標を「未達成」に戻すユースケース。達成日時(achieved_at)を空(null)にする。
 *
 * もともと未達成の目標に届いても、null のまま変わらないため、特別な確認はしない。
 * 達成と解除の履歴は残さない(チケットのスコープ外)。
 */
final class UnmarkAchievedAction
{
    public function __invoke(EnrollmentGoal $goal): EnrollmentGoal
    {
        $goal->update(['achieved_at' => null]);

        return $goal;
    }
}
