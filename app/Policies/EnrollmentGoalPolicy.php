<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;

/**
 * 個人学習目標の認可ルール。
 *
 * - 受講生本人: 自分の受講登録の目標を操作できる(プラン期間中のみ)
 * - コーチ / 管理者 / 他の受講生: 操作できない
 *
 * 目標の閲覧は受講登録詳細の中で行うため、閲覧できるかは EnrollmentPolicy::view で判断する。
 */
class EnrollmentGoalPolicy
{
    /**
     * 目標の追加。画面の追加フォームを表示するかどうかも、このメソッドで決まる。
     */
    public function create(User $user, Enrollment $enrollment): bool
    {
        return $this->canManageGoals($user, $enrollment);
    }

    public function update(User $user, EnrollmentGoal $goal): bool
    {
        return $this->canManageGoals($user, $goal->enrollment);
    }

    public function delete(User $user, EnrollmentGoal $goal): bool
    {
        return $this->canManageGoals($user, $goal->enrollment);
    }

    public function markAchieved(User $user, EnrollmentGoal $goal): bool
    {
        return $this->canManageGoals($user, $goal->enrollment);
    }

    public function unmarkAchieved(User $user, EnrollmentGoal $goal): bool
    {
        return $this->canManageGoals($user, $goal->enrollment);
    }

    /**
     * この受講登録の目標を操作してよい人か。次の 4 つをすべて満たすときだけ許可する。
     * 解除(論理削除)した受講登録は、目標からたどると null になるため、null のときも許可しない。
     *
     * 受講登録の状態(学習中 / 合格 / 学習中止)では制限しない。
     * 合格後の復習や、学習の再開を考えるときの目標も書けるようにするため(PM 確認済み)。
     */
    private function canManageGoals(User $user, ?Enrollment $enrollment): bool
    {
        return $enrollment !== null
            && $user->role === UserRole::Student
            // 卒業した受講生は閲覧だけできる。ルートの active-learning だけでは、
            // 受講登録詳細に押しても 403 になるボタンが残るため、ここでも確認する
            && $user->status === UserStatus::InProgress
            && $enrollment->user_id === $user->id
            // 解除(論理削除)した受講登録の詳細は URL から開けるため、フォームを出さないようにする
            && ! $enrollment->trashed();
    }
}
