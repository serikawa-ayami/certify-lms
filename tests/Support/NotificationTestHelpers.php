<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/**
 * 通知のテストで使う共通の部品。
 * 通知を送る仕組みはブロック3以降で作るため、テストでは通知テーブルに直接保存して用意する。
 */
trait NotificationTestHelpers
{
    /**
     * 指定したユーザー宛の通知を1件作る。
     *
     * @param array<string, mixed> $data data 列に入れる中身（指定しなかったキーは、下の初期値を使う）
     * @param bool $read true なら既読（read_at に日時を入れる）、false なら未読
     */
    protected function createNotificationFor(
        User $user,
        array $data = [],
        bool $read = false,
        ?\DateTimeInterface $createdAt = null,
    ): DatabaseNotification {
        $notification = $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'Tests\\DummyNotification',
            'data' => array_merge([
                'title' => 'テスト通知',
                'message' => 'テスト用の通知です',
                'notification_type' => 'chat_message_received',
                'url' => '/dashboard',
            ], $data),
            'read_at' => $read ? now() : null,
        ]);

        // created_at は create() で自動的に今の日時になるため、並び順のテストでは保存後に書き換える
        if ($createdAt !== null) {
            $notification->forceFill(['created_at' => $createdAt])->save();
        }

        return $notification;
    }
}
