<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Exceptions\MeetingPack\MeetingPackNotDeletableException;
use App\Models\MeetingPack;
use Illuminate\Support\Facades\DB;

/**
 * 面談パックを削除する（物理削除：DB の行そのものを消す）。
 * - 公開中のパックは削除できない（409）。受講生の購入画面に並んでいるため
 * - 下書き・アーカイブのパックは削除できる（チケットが決めているのは「公開中は削除不可」だけで、画面も公開中以外で削除ボタンを出すため）
 */
final class DestroyAction
{
    /**
     * @throws MeetingPackNotDeletableException 公開中のパックを削除しようとしたとき
     */
    public function __invoke(MeetingPack $plan): void
    {
        if ($plan->status === MeetingPackStatus::Published) {
            throw new MeetingPackNotDeletableException;
        }

        DB::transaction(fn () => $plan->delete());
    }
}
