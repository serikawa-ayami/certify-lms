<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;

/**
 * 質問掲示板のスレッドを「解決済」にするユースケース。
 *
 * - 状態を「解決済」にし、解決した日時(resolved_at)に今の時刻を入れる
 * - すでに解決済のときは何もしない。ブラウザの「戻る」やボタンの 2 回押しで同じ操作が届いても、
 *   最初に解決した日時を今の時刻で上書きしないようにするため
 */
final class ResolveAction
{
    public function __invoke(QaThread $thread): QaThread
    {
        if ($thread->status === QaThreadStatus::Resolved) {
            return $thread;
        }

        $thread->update([
            'status' => QaThreadStatus::Resolved,
            'resolved_at' => now(),
        ]);

        return $thread;
    }
}
