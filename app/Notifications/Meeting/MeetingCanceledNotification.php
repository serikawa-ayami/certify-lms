<?php

declare(strict_types=1);

namespace App\Notifications\Meeting;

use App\Models\Meeting;
use App\Notifications\UserEventNotification;

/**
 * 面談がキャンセルされたことを、面談の受講生とコーチの両方に知らせる通知（キャンセルした本人にも送る）。
 * 1つの通知を2人に送り、受け取る人（$notifiable）がキャンセルした本人か、相手の受講生か、相手のコーチかでタイトルを変える。
 * - キャンセルした本人（受講生・コーチどちらでも）：面談をキャンセルしました（{日時}）
 * - 相手が受講生（コーチがキャンセルした）：面談がキャンセルされました（{日時}）
 * - 相手がコーチ（受講生がキャンセルした）：{日時}の面談がキャンセルされました
 * - メッセージ：相談内容の先頭 50 文字
 * - 移動先：面談の詳細
 */
class MeetingCanceledNotification extends UserEventNotification
{
    /** @param Meeting $meeting キャンセル済みの面談（canceled_by_user_id にキャンセルした人が入っていること） */
    public function __construct(
        private readonly Meeting $meeting,
    ) {}

    public function toArray(object $notifiable): array
    {
        $dateTime = $this->meeting->scheduled_at->format('Y/m/d H:i');

        // 「本人か相手か」は、面談に記録したキャンセルした人（canceled_by_user_id）と比べて判断する
        $title = match (true) {
            $notifiable->getKey() === $this->meeting->canceled_by_user_id => "面談をキャンセルしました（{$dateTime}）",
            $notifiable->getKey() === $this->meeting->student_id => "面談がキャンセルされました（{$dateTime}）",
            default => "{$dateTime}の面談がキャンセルされました",
        };

        return [
            'title' => $title,
            'message' => self::excerpt($this->meeting->topic),
            'notification_type' => 'meeting_canceled',
            'url' => route('meetings.show', $this->meeting),
        ];
    }
}
