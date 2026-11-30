<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Models\QaThread;

/**
 * 質問掲示板のスレッド詳細に必要なデータを、まとめて読み込むユースケース。
 *
 * - 投稿者・資格・回答の一覧(投稿の古い順)・回答者をまとめて読み込み、回答の件数だけクエリが増えないようにする
 * - 回答数(replies_count)は、詳細画面で「未回答」バッジを出すかの判断に使う
 */
final class ShowAction
{
    public function __invoke(QaThread $thread): QaThread
    {
        return $thread
            ->load([
                'user',
                'certification',
                // 回答は「質問 → 回答 → 補足」の流れで読めるよう、投稿の古い順に並べる
                'replies' => fn ($query) => $query->oldest()->with('user'),
            ])
            ->loadCount('replies');
    }
}
