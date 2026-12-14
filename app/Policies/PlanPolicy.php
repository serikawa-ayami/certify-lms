<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Plan;
use App\Models\User;

/**
 * プラン管理の認可ルール。
 * プラン管理画面の操作は、すべて管理者だけができる（受講生・コーチは 403）。
 *
 * ここで判断するのは「誰が操作できるか（ロール）」だけ。
 * 「今の状態・つながりでその操作ができるか（例：下書き以外や受講者がいるプランは削除できない）」は Action で判断し、409 を返す。
 * Policy で状態まで判断すると、管理者が削除できないプランで削除ボタンを押したときも 403（権限なし）になってしまうため。
 * また、詳細画面の削除ボタン（show 86行目）は @can('delete') だけで表示が決まるので、ここで状態を見るとボタンが消え、
 * 確認文（88行目「下書きかつ受講者未紐づきの場合のみ削除可能」）で条件を伝える画面の作りと合わなくなる。
 *
 * メソッド名は、画面（plan/management/show.blade.php）の @can に合わせている。
 */
class PlanPolicy
{
    /** 一覧を見る：管理者のみ */
    public function viewAny(User $auth): bool
    {
        return $auth->role === UserRole::Admin;
    }

    /** 詳細を見る：管理者のみ */
    public function view(User $auth, Plan $plan): bool
    {
        return $auth->role === UserRole::Admin;
    }

    /** 新規作成（画面・保存）：管理者のみ。作成前でプランがまだないため、引数はユーザーだけ */
    public function create(User $auth): bool
    {
        return $auth->role === UserRole::Admin;
    }

    /** 編集（画面・保存）：管理者のみ。公開中のプランの編集は、新しいプランを作り変更前をアーカイブにする（UpdateAction で行う） */
    public function update(User $auth, Plan $plan): bool
    {
        return $auth->role === UserRole::Admin;
    }

    /** 削除：管理者のみ。下書き以外・受講者や受講履歴があるプランは削除できないが、その判断は削除の Action で行う（409） */
    public function delete(User $auth, Plan $plan): bool
    {
        return $auth->role === UserRole::Admin;
    }

    /** 公開する（下書き → 公開中）：管理者のみ。状態の判断は Action で行う（409） */
    public function publish(User $auth, Plan $plan): bool
    {
        return $auth->role === UserRole::Admin;
    }

    /** アーカイブ（公開中 → アーカイブ）：管理者のみ。状態の判断は Action で行う（409） */
    public function archive(User $auth, Plan $plan): bool
    {
        return $auth->role === UserRole::Admin;
    }

    /** 下書きへ戻す（アーカイブ → 下書き）：管理者のみ。状態の判断は Action で行う（409） */
    public function unarchive(User $auth, Plan $plan): bool
    {
        return $auth->role === UserRole::Admin;
    }
}
