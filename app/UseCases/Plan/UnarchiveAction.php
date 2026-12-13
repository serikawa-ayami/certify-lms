<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\PlanStatus;
use App\Exceptions\Plan\PlanInvalidTransitionException;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * アーカイブしたプランを下書きに戻す（アーカイブ → 下書き）。もう一度提供するときは、ここから「公開する」を押す。
 * - アーカイブ以外のプランから呼ばれたら、状態を変えずに 409（PlanInvalidTransitionException）にする
 *   （画面ではボタンが出ないが、URL に直接送られたときや、別のタブで状態を変えたあとの古い画面から押されたときのため）
 * - 最終更新者を、操作した管理者に変える（誰が状態を変えたか分かるようにする）
 */
final class UnarchiveAction
{
    /**
     * @throws PlanInvalidTransitionException アーカイブ以外のプランから呼ばれたとき
     */
    public function __invoke(Plan $plan, User $admin): Plan
    {
        if ($plan->status !== PlanStatus::Archived) {
            throw PlanInvalidTransitionException::forUnarchive();
        }

        return DB::transaction(function () use ($plan, $admin) {
            $plan->update([
                'status' => PlanStatus::Draft->value,
                'updated_by_user_id' => $admin->id,
            ]);

            return $plan->fresh();
        });
    }
}
