<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;

/**
 * 質問掲示板の回答の本文を更新するユースケース。回答者・どのスレッドへの回答かは変更しない。
 */
final class UpdateAction
{
    /**
     * @param array{body: string} $validated
     */
    public function __invoke(QaReply $reply, array $validated): QaReply
    {
        $reply->update([
            'body' => $validated['body'],
        ]);

        return $reply;
    }
}
