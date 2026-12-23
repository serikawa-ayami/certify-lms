<?php

declare(strict_types=1);

namespace App\Notifications\QaReply;

use App\Models\QaThread;
use App\Models\User;
use App\Notifications\UserEventNotification;

/**
 * 質問掲示板のスレッドに回答が投稿されたことを、スレッドを立てた受講生に知らせる通知。
 * - タイトル：{回答した人の名前}さんがあなたの質問に回答しました
 * - メッセージ：質問のタイトル（要件シートどおり切らずにそのまま入れる。一覧では 2 行まで表示され、はみ出した分は画面が省略する）
 * - 移動先：その質問の詳細
 */
class QaReplyReceivedNotification extends UserEventNotification
{
    public function __construct(
        private readonly QaThread $thread,
        private readonly User $replier,
    ) {}

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->replier->name.'さんがあなたの質問に回答しました',
            'message' => $this->thread->title,
            'notification_type' => 'qa_reply_received',
            'url' => route('qa-board.show', $this->thread),
        ];
    }
}
