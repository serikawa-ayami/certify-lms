<?php

declare(strict_types=1);

namespace App\Exceptions\MeetingPack;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * 面談パックの状態の切り替え（公開する / アーカイブ / 下書きへ戻す）が、合わない状態から呼ばれたときの例外（HTTP 409）。
 * 既存の Handler が、元の画面に戻して error のメッセージを表示する。
 * メッセージは forPublish() などからだけ作れるようにし、文言がばらばらにならないようにする。
 */
final class MeetingPackInvalidTransitionException extends ConflictHttpException
{
    /** 下書き以外のパックを「公開する」とき */
    public static function forPublish(): self
    {
        return new self('下書きの面談パックのみ公開できます。');
    }

    /** 公開中以外のパックを「アーカイブ」するとき */
    public static function forArchive(): self
    {
        return new self('公開中の面談パックのみアーカイブできます。');
    }

    /** アーカイブ以外のパックを「下書きへ戻す」とき */
    public static function forUnarchive(): self
    {
        return new self('アーカイブ済みの面談パックのみ下書きに戻せます。');
    }

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, $previous);
    }
}
