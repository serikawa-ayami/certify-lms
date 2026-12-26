<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use App\Models\User;

/**
 * ログインユーザー宛の未読の通知を、すべて既読にする。
 * - 自分宛の未読だけを対象にするため、他人の通知は変わらない
 * - 1件ずつ取り出して更新すると件数分の問い合わせになるため、1回の UPDATE でまとめて既読にする
 * - 未読が0件のときも、エラーにせずそのまま終わる（更新した件数として 0 を返す）
 */
final class MarkAllAsReadAction
{
    /** @return int 既読にした件数 */
    public function __invoke(User $user): int
    {
        return $user->unreadNotifications()->update(['read_at' => now()]);
    }
}
