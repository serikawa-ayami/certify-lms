<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 面談パックを新規作成する。
 * - 状態は必ず「下書き」にする（公開は詳細画面の「公開する」ボタンで行う）
 * - 作成者・最終更新者に、作成した管理者を記録する
 * - 並び順が空欄なら 0 にする（DB の初期値・画面の初期値と同じ）
 * - 説明・Stripe Price ID が空欄なら null（未設定）にする
 */
final class StoreAction
{
    /**
     * @param array{name: string, description?: ?string, meeting_count: int|string, price: int|string, stripe_price_id?: ?string, sort_order?: int|string|null} $validated
     */
    public function __invoke(User $admin, array $validated): MeetingPack
    {
        return DB::transaction(fn () => MeetingPack::create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'meeting_count' => $validated['meeting_count'],
            'price' => $validated['price'],
            'stripe_price_id' => $validated['stripe_price_id'] ?? null,
            'status' => MeetingPackStatus::Draft->value,
            'sort_order' => $validated['sort_order'] ?? 0,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]));
    }
}
