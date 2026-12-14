<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\MeetingPack;
use App\Models\User;

/**
 * 面談パック管理の認可ルール。
 * 面談パック管理画面の操作は、すべて管理者だけができる（受講生・コーチは 403）。
 *
 * ここで判断するのは「誰が操作できるか（ロール）」だけ。
 * 「今の状態でその操作ができるか（例：公開中は削除できない）」は Action で判断し、409 を返す。
 * Policy で状態まで判断すると、管理者が状態の合わない操作をしたときも 403（権限なし）になってしまうため。
 *
 * メソッド名は、画面（meeting-pack/management/show.blade.php）の @can に合わせている。
 */
class MeetingPackPolicy
{
    /** 一覧を見る：管理者のみ */
    public function viewAny(User $auth): bool
    {
        return $auth->role === UserRole::Admin;
    }

    /** 詳細を見る：管理者のみ */
    public function view(User $auth, MeetingPack $plan): bool
    {
        return $auth->role === UserRole::Admin;
    }

    /** 新規作成（画面・保存）：管理者のみ。作成前でパックがまだないため、引数はユーザーだけ */
    public function create(User $auth): bool
    {
        return $auth->role === UserRole::Admin;
    }

    /** 編集（画面・保存）：管理者のみ。公開中のパックの編集は、新しいパックを作り変更前をアーカイブにする（UpdateAction で行う） */
    public function update(User $auth, MeetingPack $plan): bool
    {
        return $auth->role === UserRole::Admin;
    }

    /** 削除：管理者のみ。公開中は削除できないが、その判断は削除の Action で行う（409） */
    public function delete(User $auth, MeetingPack $plan): bool
    {
        return $auth->role === UserRole::Admin;
    }

    /** 公開する（下書き → 公開中）：管理者のみ。状態の判断は Action で行う（409） */
    public function publish(User $auth, MeetingPack $plan): bool
    {
        return $auth->role === UserRole::Admin;
    }

    /** アーカイブ（公開中 → アーカイブ）：管理者のみ。状態の判断は Action で行う（409） */
    public function archive(User $auth, MeetingPack $plan): bool
    {
        return $auth->role === UserRole::Admin;
    }

    /** 下書きへ戻す（アーカイブ → 下書き）：管理者のみ。状態の判断は Action で行う（409） */
    public function unarchive(User $auth, MeetingPack $plan): bool
    {
        return $auth->role === UserRole::Admin;
    }
}
