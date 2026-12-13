<?php

declare(strict_types=1);

namespace App\Exceptions\Plan;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * プランの状態の切り替え（公開する / アーカイブ / 下書きへ戻す）が、合わない状態から呼ばれたときの例外（HTTP 409）。
 * 既存の Handler が、元の画面に戻して error のメッセージを表示する。
 * メッセージは forPublish() などからだけ作れるようにし、文言がばらばらにならないようにする。
 * 同じフォルダの PlanNotPublishedException（422）は「招待・延長で公開中以外のプランを選んだとき」用で、場面も番号も違うため使い回さない。
 */
final class PlanInvalidTransitionException extends ConflictHttpException
{
    /** 下書き以外のプランを「公開する」とき */
    public static function forPublish(): self
    {
        return new self('下書きのプランのみ公開できます。');
    }

    /** 公開中以外のプランを「アーカイブ」するとき */
    public static function forArchive(): self
    {
        return new self('公開中のプランのみアーカイブできます。');
    }

    /** アーカイブ以外のプランを「下書きへ戻す」とき */
    public static function forUnarchive(): self
    {
        return new self('アーカイブ済みのプランのみ下書きに戻せます。');
    }

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, $previous);
    }
}
