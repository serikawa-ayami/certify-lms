<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\EnrollmentGoal;

/**
 * 個人学習目標を「達成済み」にするユースケース。達成日時(achieved_at)に今の時刻を入れる。
 *
 * すでに達成済みのときは何もしない。ボタンの 2 回押しなどで同じ操作が届いても、
 * 最初に達成した日時を今の時刻で上書きしないようにするため(PM 確認済み)。
 */
final class MarkAchievedAction
{
    public function __invoke(EnrollmentGoal $goal): EnrollmentGoal
    {
        if ($goal->isAchieved()) {
            return $goal;
        }

        $goal->update(['achieved_at' => now()]);

        return $goal;
    }
}
