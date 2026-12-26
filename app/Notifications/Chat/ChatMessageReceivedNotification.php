<?php

declare(strict_types=1);

namespace App\Notifications\Chat;

use App\Models\ChatMessage;
use App\Models\User;
use App\Notifications\UserEventNotification;

/**
 * チャットでメッセージが送られたことを、ルームのほかの参加者（受講生・担当コーチ）に知らせる通知。
 * - タイトル：{送った人の名前}さんからチャットが届きました
 * - メッセージ：本文の先頭 50 文字（50 文字より長いときは最後に「…」を付ける）
 * - 移動先：そのチャットルーム
 */
class ChatMessageReceivedNotification extends UserEventNotification
{
    public function __construct(
        private readonly ChatMessage $chatMessage,
        private readonly User $sender,
    ) {}

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->sender->name.'さんからチャットが届きました',
            'message' => self::excerpt($this->chatMessage->body),
            'notification_type' => 'chat_message_received',
            'url' => route('chat.show', $this->chatMessage->chat_room_id),
        ];
    }
}
