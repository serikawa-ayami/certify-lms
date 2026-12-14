<?php

declare(strict_types=1);

namespace App\Exceptions\Plan;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * 下書き以外（公開中・アーカイブ）のプランを削除しようとしたときの例外（HTTP 409）。
 * 既存の Handler が、元の画面に戻して error のメッセージを表示する。
 * 「状態のせいで削除できない」ことを表す（資格マスタの CertificationNotDeletableException と同じ名前の付け方）。
 * 受講者・受講履歴とつながっていて削除できないときは、PlanInUseException を使う。
 */
final class PlanNotDeletableException extends ConflictHttpException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('下書きのプランのみ削除できます。', $previous);
    }
}
