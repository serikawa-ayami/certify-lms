<?php

declare(strict_types=1);

namespace App\Notifications\Meeting;

use App\Models\Meeting;
use App\Notifications\UserEventNotification;

/**
 * 面談が予約されたことを、受講生（予約した本人）と自動で割り当てられたコーチの両方に知らせる通知。
 * 1つの通知を2人に送り、受け取る人（$notifiable）が受講生かコーチかでタイトルを変える。
 * - 受講生：面談日時を予約しました（{日時}）
 * - コーチ：{受講生の名前}さんとの面談が予約されました（{日時}）
 * - メッセージ：相談内容の先頭 50 文字
 * - 移動先：面談の詳細（受講生・コーチの両方が開ける当事者共通のルート）
 */
class MeetingReservedNotification extends UserEventNotification
{
    public function __construct(
        private readonly Meeting $meeting,
    ) {}

    public function toArray(object $notifiable): array
    {
        // 日時は「2026/12/20 14:00」の形。アプリの時刻は日本時間（config/app.php の timezone）
        $dateTime = $this->meeting->scheduled_at->format('Y/m/d H:i');

        // 受け取る人が面談の受講生なら受講生向け、そうでなければ（＝担当コーチ）コーチ向けの文面にする
        $title = $notifiable->getKey() === $this->meeting->student_id
            ? "面談日時を予約しました（{$dateTime}）"
            : "{$this->meeting->student->name}さんとの面談が予約されました（{$dateTime}）";

        return [
            'title' => $title,
            'message' => self::excerpt($this->meeting->topic),
            'notification_type' => 'meeting_reserved',
            'url' => route('meetings.show', $this->meeting),
        ];
    }
}
