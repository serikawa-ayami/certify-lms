<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\PlanStatus;
use App\Exceptions\Plan\PlanInUseException;
use App\Exceptions\Plan\PlanNotDeletableException;
use App\Models\Plan;
use Illuminate\Support\Facades\DB;

/**
 * プランを削除する（物理削除：DB の行そのものを消す）。
 * 削除できるのは「下書き」で、受講者と受講履歴が 1 件もないプランだけ。確認する順番は ①状態 → ②つながり。
 *
 * ① 下書き以外（公開中・アーカイブ）は削除できない（409：PlanNotDeletableException）
 * ② 受講者（卒業・退会を含む）や受講履歴があれば削除できない（409：PlanInUseException）
 *    - DB.users・DB.user_plan_logs は、参照しているプランの削除を DB が拒否する（restrictOnDelete）。
 *      ここで先に確認しないと、DB のエラーで 500 になってしまう
 *    - 退会した人は SoftDelete（deleted_at が入るだけで行は残る）のため、withTrashed() で含めて確認する
 *    - 招待を送り直すときにプランを変えると、前のプランには受講履歴だけが残ることがあるため、受講履歴も確認する
 *    - 「1 人でもいるか」が分かればよいので、count() ではなく exists() で確認する（全員を数えなくて済む）
 */
final class DestroyAction
{
    /**
     * @throws PlanNotDeletableException 下書き以外のプランを削除しようとしたとき
     * @throws PlanInUseException 受講者や受講履歴とつながっているプランを削除しようとしたとき
     */
    public function __invoke(Plan $plan): void
    {
        if ($plan->status !== PlanStatus::Draft) {
            throw new PlanNotDeletableException;
        }

        if ($plan->users()->withTrashed()->exists() || $plan->userPlanLogs()->exists()) {
            throw new PlanInUseException;
        }

        DB::transaction(fn () => $plan->delete());
    }
}
