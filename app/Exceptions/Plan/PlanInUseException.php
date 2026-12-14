<?php

declare(strict_types=1);

namespace App\Exceptions\Plan;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * 受講者（卒業・退会を含む）や受講履歴とつながっているプランを削除しようとしたときの例外（HTTP 409）。
 * 既存の Handler が、元の画面に戻して error のメッセージを表示する。
 * 「使われているから削除できない」ことを表す（資格分類マスタの CertificationCategoryInUseException と同じ名前の付け方・同じ形のメッセージ）。
 */
final class PlanInUseException extends ConflictHttpException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('このプランは受講者に紐付いているため削除できません。', $previous);
    }
}
