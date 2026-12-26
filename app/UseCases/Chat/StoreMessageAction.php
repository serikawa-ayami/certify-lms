<?php

declare(strict_types=1);

namespace App\UseCases\Chat;

use App\Events\ChatMessageSent;
use App\Models\ChatMember;
use App\Models\ChatMessage;
use App\Models\ChatRoom;
use App\Models\User;
use App\Notifications\Chat\ChatMessageReceivedNotification;
use App\Services\UserNotificationService;
use Illuminate\Support\Facades\DB;

/**
 * ChatRoom にメッセージを INSERT し、送信者の既読時刻を更新したうえで Broadcast を発火する Action。
 *
 * - INSERT 後、ChatMessage::booted() が `chat_rooms.last_message_at` を denormalize 更新する
 * - 送信者自身の `ChatMember.last_read_at = now()` を UPDATE(自分のメッセージは未読としてカウントしない)
 * - 通信失敗が DB 整合性に波及しないよう Pusher Broadcast は `DB::afterCommit()` で送る
 * - 担当コーチ未割当の判定は Controller 側で実施済(`CertificationCoachNotAssignedForChatException` 振り分け)
 * - ルームのほかの参加者（受講生・担当コーチ）に、アプリ内通知とメールで知らせる（S-B-04）。
 *   送った本人・管理者・受講中以外の人には送らない。送るのは保存が確定してから（UserNotificationService）
 */
final class StoreMessageAction
{
    /**
     * __invoke の引数（送信者・ルーム・入力値）は変えずに、通知を送る係はコンストラクタで受け取る。
     * Controller からは app() 経由で作られるため、Laravel が自動で UserNotificationService を渡してくれる。
     */
    public function __construct(
        private readonly UserNotificationService $notifier,
    ) {}

    /**
     * @param array{body: string} $validated
     */
    public function __invoke(User $sender, ChatRoom $room, array $validated): ChatMessage
    {
        return DB::transaction(function () use ($sender, $room, $validated) {
            $message = ChatMessage::create([
                'chat_room_id' => $room->id,
                'sender_user_id' => $sender->id,
                'body' => $validated['body'],
            ]);

            ChatMember::query()
                ->where('chat_room_id', $room->id)
                ->where('user_id', $sender->id)
                ->update(['last_read_at' => now()]);

            DB::afterCommit(function () use ($message): void {
                broadcast(new ChatMessageSent($message->load('sender')))->toOthers();
            });

            // ルームの参加者全員を候補として渡し、送った本人（actor）などは UserNotificationService の中で外す。
            // 退会して論理削除された参加者は、user が null になるので送られない
            $this->notifier->send(
                $room->members()->with('user')->get()->pluck('user'),
                new ChatMessageReceivedNotification($message, $sender),
                actor: $sender,
            );

            return $message;
        });
    }
}
