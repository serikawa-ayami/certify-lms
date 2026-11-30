<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;

/**
 * 質問掲示板のスレッドに回答を投稿するユースケース。
 *
 * 回答者(user_id)はログイン中のユーザー、どのスレッドへの回答か(qa_thread_id)は URL のスレッドにする。
 * どちらもフォームの値は使わない(他人になりすましたり、別のスレッドに回答したりできないようにするため)。
 */
final class StoreAction
{
    /**
     * @param array{body: string} $validated
     */
    public function __invoke(QaThread $thread, User $author, array $validated): QaReply
    {
        return QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => $validated['body'],
        ]);
    }
}
