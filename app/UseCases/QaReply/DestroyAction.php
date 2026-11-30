<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;

/**
 * 質問掲示板の回答を削除するユースケース(物理削除)。
 * 「誰が削除できるか」(回答した本人 / 管理者)は、呼び出す前に QaReplyPolicy::delete で確認する。
 */
final class DestroyAction
{
    public function __invoke(QaReply $reply): void
    {
        $reply->delete();
    }
}
