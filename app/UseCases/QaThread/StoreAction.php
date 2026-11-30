<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;
use App\Models\User;

/**
 * 質問掲示板のスレッドを投稿するユースケース。
 *
 * - 投稿者(user_id)は、フォームの値ではなくログイン中のユーザーにする(他人になりすまして投稿できないようにするため)
 * - 投稿した時点の状態は「未解決」。解決した日時は空(null)
 */
final class StoreAction
{
    /**
     * @param array{certification_id: string, title: string, body: string} $validated
     */
    public function __invoke(User $author, array $validated): QaThread
    {
        return QaThread::create([
            'user_id' => $author->id,
            'certification_id' => $validated['certification_id'],
            'title' => $validated['title'],
            'body' => $validated['body'],
            'status' => QaThreadStatus::Open,
            'resolved_at' => null,
        ]);
    }
}
