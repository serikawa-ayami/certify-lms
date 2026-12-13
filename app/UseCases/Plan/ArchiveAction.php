<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\PlanStatus;
use App\Exceptions\Plan\PlanInvalidTransitionException;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * プランをアーカイブする（公開中 → アーカイブ）。終売のため、招待・プラン延長の選択肢から外れる（既存の Plan::published() で絞り込まれるため）。
 * - 受講中・招待中の人の plan_id は変えない（チケット「受講中ユーザーの参照は維持される」）
 * - 公開中以外のプランから呼ばれたら、状態を変えずに 409（PlanInvalidTransitionException）にする
 *   （画面ではボタンが出ないが、URL に直接送られたときや、別のタブで状態を変えたあとの古い画面から押されたときのため）
 * - 最終更新者を、操作した管理者に変える（誰が状態を変えたか分かるようにする）
 */
final class ArchiveAction
{
    /**
     * @throws PlanInvalidTransitionException 公開中以外のプランから呼ばれたとき
     */
    public function __invoke(Plan $plan, User $admin): Plan
    {
        if ($plan->status !== PlanStatus::Published) {
            throw PlanInvalidTransitionException::forArchive();
        }

        return DB::transaction(function () use ($plan, $admin) {
            $plan->update([
                'status' => PlanStatus::Archived->value,
                'updated_by_user_id' => $admin->id,
            ]);

            return $plan->fresh();
        });
    }
}
