<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;

/**
 * 質問掲示板のスレッドを「未解決」に戻すユースケース。
 *
 * 状態を「未解決」に戻し、解決した日時(resolved_at)を空(null)にする。
 * 画面は「解決済のときだけ解決日時を表示する」作りのため、日時を残しても見た目は変わらない。
 * それでも空にするのは、「resolved_at に値がある = 今、解決済である」というデータの意味をそろえ、
 * DB を直接見たときや集計したときに、古い解決日時が残って誤解されないようにするため。
 */
final class UnresolveAction
{
    public function __invoke(QaThread $thread): QaThread
    {
        $thread->update([
            'status' => QaThreadStatus::Open,
            'resolved_at' => null,
        ]);

        return $thread;
    }
}
