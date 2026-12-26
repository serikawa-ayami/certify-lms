<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知（Laravel 標準の DatabaseNotification）の認可ルール。
 * 他人宛の通知は既読にできない（403）。
 *
 * 通知一覧と全件既読は、ログインユーザー自身の通知だけを取り出して処理するため、Policy は使わない。
 * URL に通知の id が入る「1件既読」だけ、他人の通知の id を送られる可能性があるので、ここで本人かどうかを確かめる。
 */
class DatabaseNotificationPolicy
{
    /**
     * 1件既読：自分宛の通知のときだけ許可する。
     * 「誰宛か」は notifiable_type（モデルの種類）と notifiable_id（そのモデルの id）の2列で表されるため、両方を比べる。
     */
    public function markAsRead(User $auth, DatabaseNotification $notification): bool
    {
        return $notification->notifiable_type === $auth->getMorphClass()
            && $notification->notifiable_id === $auth->getKey();
    }
}
