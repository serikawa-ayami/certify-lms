<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * 業務イベントの通知（チャット・質問掲示板の回答・面談の予約／キャンセル）の共通の形。
 * 種類ごとのクラスは toArray()（アプリ内通知の中身）だけを書き、メールはその中身から同じ形で作る。
 *
 * - 送る手段：アプリ内通知（database）→ メール（mail）の順。先にアプリ内通知を保存するので、メールが失敗しても残る
 * - メール：件名は通知のタイトル、本文は message と「確認する」ボタン（url へ移動）
 *   書き方と署名は、既存のパスワード再設定メール（ResetPasswordNotification）に合わせる
 * - キュー（ShouldQueue）は使わない。その場ですぐ送る（キューでの非同期化はスコープ外）
 */
abstract class UserEventNotification extends Notification
{
    /**
     * アプリ内通知の中身（data 列に JSON で保存される）。画面（notification-row）が読むキーと、移動先の url。
     *
     * @return array{title: string, message: string, notification_type: string, url: string}
     */
    abstract public function toArray(object $notifiable): array;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        return (new MailMessage)
            ->subject($data['title'])
            ->greeting('Certify LMS をご利用の皆様へ')
            ->line($data['title'])
            ->line($data['message'])
            ->action('確認する', $data['url'])
            ->salutation('Certify LMS 運営チーム');
    }

    /**
     * 本文などを、先頭から決まった文字数だけ取り出す（長いときは最後に「…」を付ける）。
     * Str::limit は表示の幅で数える（全角は 1 文字を 2 と数える）ため、日本語だと半分の文字数で切れてしまう。
     * 要件の「先頭 50 文字」に合わせるため、文字数で数える mb_strlen / mb_substr を使う。
     */
    protected static function excerpt(string $text, int $length = 50): string
    {
        return mb_strlen($text) > $length
            ? mb_substr($text, 0, $length).'…'
            : $text;
    }
}
