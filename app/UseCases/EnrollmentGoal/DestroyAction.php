<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\EnrollmentGoal;

/**
 * 個人学習目標を削除するユースケース(物理削除。履歴は残さない)。
 * 「誰が削除できるか」(受講生本人)は、呼び出す前に EnrollmentGoalPolicy::delete で確認する。
 */
final class DestroyAction
{
    public function __invoke(EnrollmentGoal $goal): void
    {
        $goal->delete();
    }
}
