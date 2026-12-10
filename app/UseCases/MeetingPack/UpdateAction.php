<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 面談パックの基本情報を編集する。パックの状態によって、やり方が変わる。
 *
 * 【下書き・アーカイブのパック】そのパックを更新する
 * - 状態は変えない（状態の切り替えは詳細画面のボタンで行う）
 * - 最終更新者だけを、編集した管理者に変える（作成者は「最初に作った人」なので変えない）
 * - 並び順が空欄なら、今の値のまま
 *
 * 【公開中のパック】更新せずに、新しいパックを作る（PM 確認済み：パックの更新履歴をレコードとして残すため）
 * - 新しいパック：入力した内容で「公開中」として作る。作成者・最終更新者は、編集した管理者
 * - 変更前のパック：名前・価格などの内容は変えずに「アーカイブ」にする。最終更新者は、編集した管理者（誰がアーカイブにしたか分かるようにする）
 * - 並び順が空欄なら、変更前のパックの値を引き継ぐ（受講生の購入画面で、並ぶ位置が変わらないようにする）
 * - 何も変えずに保存したときは、新しいパックを作らない（意味のない履歴を増やさないため）
 *
 * どちらの場合も、説明・Stripe Price ID を空欄にしたら null（未設定）にする。
 */
final class UpdateAction
{
    /**
     * @param array{name: string, description?: ?string, meeting_count: int|string, price: int|string, stripe_price_id?: ?string, sort_order?: int|string|null} $validated
     */
    public function __invoke(MeetingPack $plan, User $admin, array $validated): UpdateResult
    {
        // フォームの内容（並び順が空欄なら、今のパックの値を使う）
        $attributes = [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'meeting_count' => $validated['meeting_count'],
            'price' => $validated['price'],
            'stripe_price_id' => $validated['stripe_price_id'] ?? null,
            'sort_order' => $validated['sort_order'] ?? $plan->sort_order,
        ];

        if ($plan->status !== MeetingPackStatus::Published) {
            return $this->updateInPlace($plan, $admin, $attributes);
        }

        // 公開中のパックを、何も変えずに保存したとき：新しいパックを作らない
        if (! $this->hasChanges($plan, $attributes)) {
            return new UpdateResult(plan: $plan, replaced: false, changed: false);
        }

        return $this->replaceWithNewPack($plan, $admin, $attributes);
    }

    /**
     * 下書き・アーカイブのパック：そのパックを更新する
     *
     * @param array<string, mixed> $attributes
     */
    private function updateInPlace(MeetingPack $plan, User $admin, array $attributes): UpdateResult
    {
        DB::transaction(fn () => $plan->update([
            ...$attributes,
            'updated_by_user_id' => $admin->id,
        ]));

        return new UpdateResult(plan: $plan->fresh(), replaced: false, changed: true);
    }

    /**
     * 公開中のパック：新しいパック（公開中）を作り、変更前のパックをアーカイブにする。
     * 2 つの変更は、片方だけ成功することがないように、1 つのトランザクションで行う。
     *
     * @param array<string, mixed> $attributes
     */
    private function replaceWithNewPack(MeetingPack $plan, User $admin, array $attributes): UpdateResult
    {
        $newPlan = DB::transaction(function () use ($plan, $admin, $attributes) {
            $plan->update([
                'status' => MeetingPackStatus::Archived->value,
                'updated_by_user_id' => $admin->id,
            ]);

            return MeetingPack::create([
                ...$attributes,
                'status' => MeetingPackStatus::Published->value,
                'created_by_user_id' => $admin->id,
                'updated_by_user_id' => $admin->id,
            ]);
        });

        return new UpdateResult(plan: $newPlan, replaced: true, changed: true);
    }

    /**
     * フォームの内容が、今のパックと 1 つでも違うかを調べる（パック自体は変更しない）。
     * コピーに入力を入れて isDirty() で比べるため、"3" と 3 のような文字と数字の違いは「同じ」と判断される。
     *
     * @param array<string, mixed> $attributes
     */
    private function hasChanges(MeetingPack $plan, array $attributes): bool
    {
        return (clone $plan)->fill($attributes)->isDirty();
    }
}
