<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 面談パックの基本情報を更新する。
 * - 状態は変えない（状態の切り替えは詳細画面のボタンで行う）
 * - 最終更新者だけを、編集した管理者に変える（作成者は「最初に作った人」なので変えない）
 * - 並び順が空欄なら、今の値のまま（既存の CertificationCategory の更新と同じ扱い）
 * - 説明・Stripe Price ID を空欄にしたら null（未設定）にする
 */
final class UpdateAction
{
    /**
     * @param array{name: string, description?: ?string, meeting_count: int|string, price: int|string, stripe_price_id?: ?string, sort_order?: int|string|null} $validated
     */
    public function __invoke(MeetingPack $plan, User $admin, array $validated): MeetingPack
    {
        return DB::transaction(function () use ($plan, $admin, $validated) {
            $plan->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'meeting_count' => $validated['meeting_count'],
                'price' => $validated['price'],
                'stripe_price_id' => $validated['stripe_price_id'] ?? null,
                'sort_order' => $validated['sort_order'] ?? $plan->sort_order,
                'updated_by_user_id' => $admin->id,
            ]);

            return $plan->fresh();
        });
    }
}
