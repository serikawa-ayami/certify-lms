<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Models\Plan;

/**
 * UpdateAction が返す「編集の結果」。Controller が、移動先とメッセージを決めるために使う。
 *
 * - plan: 編集後に表示するプラン（公開中のプランを編集したときは、新しく作ったプラン）
 * - replaced: 公開中のプランを編集したため、新しいプランを作り、変更前のプランをアーカイブにしたか
 * - changed: 何か変更があったか（公開中のプランを、何も変えずに保存したときだけ false）
 */
final readonly class UpdateResult
{
    public function __construct(
        public Plan $plan,
        public bool $replaced,
        public bool $changed,
    ) {}
}
