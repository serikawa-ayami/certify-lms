<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知を1件既読にして、クリック後の移動先の URL を返す。
 * - 既読にする処理（markAsRead）は、未読のときだけ read_at に日時を入れる。すでに既読なら何も変えない
 * - 移動先は、通知を送るときに data の url に保存した URL。url がない（文字列でない）通知は、通知一覧に戻す
 * - 本人の通知かどうかは、呼び出す前に Controller で Policy を使って確かめる（他人の通知なら 403）
 */
final class MarkAsReadAction
{
    public function __invoke(DatabaseNotification $notification): string
    {
        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        return is_string($url) && $url !== '' ? $url : route('notifications.index');
    }
}
