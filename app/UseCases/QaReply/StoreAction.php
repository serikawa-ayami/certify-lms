<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use App\Notifications\QaReply\QaReplyReceivedNotification;
use App\Services\UserNotificationService;

/**
 * 質問掲示板のスレッドに回答を投稿するユースケース。
 *
 * 回答者(user_id)はログイン中のユーザー、どのスレッドへの回答か(qa_thread_id)は URL のスレッドにする。
 * どちらもフォームの値は使わない(他人になりすましたり、別のスレッドに回答したりできないようにするため)。
 *
 * 回答を保存したら、スレッドを立てた受講生にアプリ内通知とメールで知らせる(S-B-04)。
 * 自分のスレッドに自分で回答したとき・スレッドを立てた人が卒業や退会をしているときは送らない(UserNotificationService)。
 */
final class StoreAction
{
    /**
     * __invoke の引数(スレッド・回答者・入力値)は変えずに、通知を送る係はコンストラクタで受け取る。
     * Controller からは Laravel が作るため、UserNotificationService は自動で渡される。
     */
    public function __construct(
        private readonly UserNotificationService $notifier,
    ) {}

    /**
     * @param array{body: string} $validated
     */
    public function __invoke(QaThread $thread, User $author, array $validated): QaReply
    {
        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => $validated['body'],
        ]);

        // 受け取る候補はスレッドを立てた人だけ。回答した本人(actor)なら UserNotificationService の中で外す。
        // トランザクションの外なので、保存(create)が終わった今、その場で送られる。
        // 退会して論理削除された人は $thread->user が null になり、送られない
        $this->notifier->send(
            [$thread->user],
            new QaReplyReceivedNotification($thread, $author),
            actor: $author,
        );

        return $reply;
    }
}
