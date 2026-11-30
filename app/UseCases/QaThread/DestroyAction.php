<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Models\QaThread;

/**
 * 質問掲示板のスレッドを削除するユースケース(物理削除)。
 *
 * スレッドに付いた回答は、qa_replies テーブルの外部キー(cascadeOnDelete)で一緒に削除される。
 * 「誰が削除できるか」(投稿者本人は回答 0 件のときだけ / 管理者はいつでも)は、呼び出す前に QaThreadPolicy::delete で確認する。
 */
final class DestroyAction
{
    public function __invoke(QaThread $thread): void
    {
        $thread->delete();
    }
}
