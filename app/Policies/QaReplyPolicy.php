<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;

/**
 * 質問掲示板の回答の認可ルール。
 *
 * - admin: 回答の投稿・編集はできない。任意の回答を削除できる(モデレーション)
 * - coach / student: 閲覧できるスレッドに回答できる。自分の回答は編集・削除できる
 */
class QaReplyPolicy
{
    public function __construct(
        private readonly QaThreadPolicy $threadPolicy,
    ) {}

    /**
     * 回答の投稿。
     *
     * 回答できる範囲は「そのスレッドを閲覧できるか」(QaThreadPolicy::view)と同じにする。
     * 解決済のスレッドにも回答できる。解決後も補足や別の解き方を書けたほうが、集合知として役に立つため。
     */
    public function create(User $user, QaThread $thread): bool
    {
        if ($user->role === UserRole::Admin) {
            return false;
        }

        return $this->threadPolicy->view($user, $thread);
    }

    public function update(User $user, QaReply $reply): bool
    {
        return $this->isAuthor($user, $reply);
    }

    public function delete(User $user, QaReply $reply): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }

        return $this->isAuthor($user, $reply);
    }

    private function isAuthor(User $user, QaReply $reply): bool
    {
        return $reply->user_id === $user->id;
    }
}
