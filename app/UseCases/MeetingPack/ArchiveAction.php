<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Exceptions\MeetingPack\MeetingPackInvalidTransitionException;
use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 面談パックをアーカイブする（公開中 → アーカイブ）。終売のため、受講生の購入画面に並ばなくなる。
 * - 公開中以外のパックから呼ばれたら、状態を変えずに 409（MeetingPackInvalidTransitionException）にする
 *   （画面ではボタンが出ないが、URL に直接送られたときや、別のタブで状態を変えたあとの古い画面から押されたときのため）
 * - 最終更新者を、操作した管理者に変える（誰が状態を変えたか分かるようにする）
 */
final class ArchiveAction
{
    /**
     * @throws MeetingPackInvalidTransitionException 公開中以外のパックから呼ばれたとき
     */
    public function __invoke(MeetingPack $plan, User $admin): MeetingPack
    {
        if ($plan->status !== MeetingPackStatus::Published) {
            throw MeetingPackInvalidTransitionException::forArchive();
        }

        return DB::transaction(function () use ($plan, $admin) {
            $plan->update([
                'status' => MeetingPackStatus::Archived->value,
                'updated_by_user_id' => $admin->id,
            ]);

            return $plan->fresh();
        });
    }
}
