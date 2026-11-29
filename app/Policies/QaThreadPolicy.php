<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Models\QaThread;
use App\Models\User;

/**
 * 質問掲示板のスレッドの認可ルール。
 *
 * - admin: 全資格(公開停止中も含む)のスレッドを閲覧・削除できる。投稿・編集・解決マークはできない
 * - coach: 担当資格(公開中のみ)のスレッドを閲覧できる。投稿・編集・削除・解決マークはできない
 * - student: 公開中の全資格のスレッドを閲覧・投稿できる。自分のスレッドは編集・削除・解決マークができる
 *
 * 受講中ユーザーのみの制限は、ルートの active-learning Middleware で行う。
 */
class QaThreadPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Student, UserRole::Coach, UserRole::Admin], true);
    }

    public function view(User $user, QaThread $thread): bool
    {
        $certification = $thread->certification;

        return match ($user->role) {
            UserRole::Admin => true,
            UserRole::Student => $certification->status === CertificationStatus::Published,
            UserRole::Coach => $certification->status === CertificationStatus::Published
                && $certification->coaches()->where('users.id', $user->id)->exists(),
            default => false,
        };
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Student;
    }

    public function update(User $user, QaThread $thread): bool
    {
        return $this->isAuthor($user, $thread);
    }

    /**
     * スレッドの削除。
     *
     * - 投稿者本人: 回答が 0 件のときだけ削除できる。
     *   回答が付いたあとに削除すると、回答してくれた人の回答も一緒に消えてしまい、
     *   質問・回答を集合知として残すという掲示板の目的に反するため。
     * - 管理者: 不適切な投稿に対応するため、回答があってもいつでも削除できる(モデレーション)。
     */
    public function delete(User $user, QaThread $thread): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }

        return $this->isAuthor($user, $thread) && ! $thread->replies()->exists();
    }

    public function resolve(User $user, QaThread $thread): bool
    {
        return $this->isAuthor($user, $thread);
    }

    public function unresolve(User $user, QaThread $thread): bool
    {
        return $this->isAuthor($user, $thread);
    }

    private function isAuthor(User $user, QaThread $thread): bool
    {
        return $thread->user_id === $user->id;
    }
}
