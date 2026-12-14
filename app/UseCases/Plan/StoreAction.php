<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\PlanStatus;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * プランを新規作成する。
 * - 状態は必ず「下書き」にする（公開は詳細画面の「公開する」ボタンで行う）
 * - 作成者・最終更新者に、作成した管理者を記録する
 * - 並び順が空欄なら 0 にする（DB の初期値・画面の初期値と同じ）
 * - 説明が空欄なら null（未設定）にする
 */
final class StoreAction
{
    /**
     * @param array{name: string, description?: ?string, duration_days: int|string, default_meeting_quota: int|string, sort_order?: int|string|null} $validated
     */
    public function __invoke(User $admin, array $validated): Plan
    {
        return DB::transaction(fn () => Plan::create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'duration_days' => $validated['duration_days'],
            'default_meeting_quota' => $validated['default_meeting_quota'],
            'status' => PlanStatus::Draft->value,
            'sort_order' => $validated['sort_order'] ?? 0,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]));
    }
}
