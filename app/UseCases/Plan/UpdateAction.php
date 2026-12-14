<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\PlanStatus;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * プランの基本情報を編集する。プランの状態によって、やり方が変わる。
 *
 * 【下書き・アーカイブのプラン】そのプランを更新する
 * - 状態は変えない（状態の切り替えは詳細画面のボタンで行う）
 * - 最終更新者だけを、編集した管理者に変える（作成者は「最初に作った人」なので変えない）
 * - 並び順が空欄なら、今の値のまま
 *
 * 【公開中のプラン】更新せずに、新しいプランを作る（面談パックと同じ方法。PM 確認済み：招待中の受講生の条件を守り、更新履歴をレコードとして残すため）
 * - 新しいプラン：入力した内容で「公開中」として作る。作成者・最終更新者は、編集した管理者
 * - 変更前のプラン：内容は変えずに「アーカイブ」にする。最終更新者は、編集した管理者（誰がアーカイブにしたか分かるようにする）
 * - 受講者（受講中・招待中の人の plan_id）は、変更前のプランに残す。
 *   招待中の人はオンボーディング完了時にプランの受講期間・面談回数を読むため（OnboardAction）、
 *   変更前のプランに残すことで、招待したときの条件のまま受講を始められる
 * - 並び順が空欄なら、変更前のプランの値を引き継ぐ（招待・延長の選択肢で、並ぶ位置が変わらないようにする）
 * - 何も変えずに保存したときは、新しいプランを作らない（意味のない履歴を増やさないため）
 *
 * どちらの場合も、説明を空欄にしたら null（未設定）にする。
 */
final class UpdateAction
{
    /**
     * @param array{name: string, description?: ?string, duration_days: int|string, default_meeting_quota: int|string, sort_order?: int|string|null} $validated
     */
    public function __invoke(Plan $plan, User $admin, array $validated): UpdateResult
    {
        // フォームの内容（並び順が空欄なら、今のプランの値を使う）
        $attributes = [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'duration_days' => $validated['duration_days'],
            'default_meeting_quota' => $validated['default_meeting_quota'],
            'sort_order' => $validated['sort_order'] ?? $plan->sort_order,
        ];

        if ($plan->status !== PlanStatus::Published) {
            return $this->updateInPlace($plan, $admin, $attributes);
        }

        // 公開中のプランを、何も変えずに保存したとき：新しいプランを作らない
        if (! $this->hasChanges($plan, $attributes)) {
            return new UpdateResult(plan: $plan, replaced: false, changed: false);
        }

        return $this->replaceWithNewPlan($plan, $admin, $attributes);
    }

    /**
     * 下書き・アーカイブのプラン：そのプランを更新する
     *
     * @param array<string, mixed> $attributes
     */
    private function updateInPlace(Plan $plan, User $admin, array $attributes): UpdateResult
    {
        DB::transaction(fn () => $plan->update([
            ...$attributes,
            'updated_by_user_id' => $admin->id,
        ]));

        return new UpdateResult(plan: $plan->fresh(), replaced: false, changed: true);
    }

    /**
     * 公開中のプラン：新しいプラン（公開中）を作り、変更前のプランをアーカイブにする。
     * 2 つの変更は、片方だけ成功することがないように、1 つのトランザクションで行う。
     * 受講者の plan_id は変えない（変更前のプランに残す）。
     *
     * @param array<string, mixed> $attributes
     */
    private function replaceWithNewPlan(Plan $plan, User $admin, array $attributes): UpdateResult
    {
        $newPlan = DB::transaction(function () use ($plan, $admin, $attributes) {
            $plan->update([
                'status' => PlanStatus::Archived->value,
                'updated_by_user_id' => $admin->id,
            ]);

            return Plan::create([
                ...$attributes,
                'status' => PlanStatus::Published->value,
                'created_by_user_id' => $admin->id,
                'updated_by_user_id' => $admin->id,
            ]);
        });

        return new UpdateResult(plan: $newPlan, replaced: true, changed: true);
    }

    /**
     * フォームの内容が、今のプランと 1 つでも違うかを調べる（プラン自体は変更しない）。
     * コピーに入力を入れて isDirty() で比べるため、"30" と 30 のような文字と数字の違いは「同じ」と判断される。
     *
     * @param array<string, mixed> $attributes
     */
    private function hasChanges(Plan $plan, array $attributes): bool
    {
        return (clone $plan)->fill($attributes)->isDirty();
    }
}
