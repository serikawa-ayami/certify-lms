<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Models\MeetingPack;

/**
 * UpdateAction が返す「編集の結果」。Controller が、移動先とメッセージを決めるために使う。
 *
 * - plan: 編集後に表示するパック（公開中のパックを編集したときは、新しく作ったパック）
 * - replaced: 公開中のパックを編集したため、新しいパックを作り、変更前のパックをアーカイブにしたか
 * - changed: 何か変更があったか（公開中のパックを、何も変えずに保存したときだけ false）
 */
final readonly class UpdateResult
{
    public function __construct(
        public MeetingPack $plan,
        public bool $replaced,
        public bool $changed,
    ) {}
}
