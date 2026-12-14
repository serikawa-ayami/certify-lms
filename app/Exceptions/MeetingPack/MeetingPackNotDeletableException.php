<?php

declare(strict_types=1);

namespace App\Exceptions\MeetingPack;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * 公開中の面談パックを削除しようとしたときの例外（HTTP 409）。
 * 公開中のパックは受講生の購入画面に並んでいるため削除できない。既存の Handler が、元の画面に戻して error のメッセージを表示する。
 * メッセージは 1 種類だけなので、作るときにメッセージを渡さない形にしている（資格マスタの CertificationNotDeletableException と同じ形）。
 */
final class MeetingPackNotDeletableException extends ConflictHttpException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('公開中の面談パックは削除できません。', $previous);
    }
}
