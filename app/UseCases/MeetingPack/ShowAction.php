<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Models\MeetingPack;

/**
 * 面談パック管理の詳細を取得する。
 * 画面のメタ情報に出す「作成者」「最終更新者」の名前を、まとめて取得しておく。
 * 購入履歴は、購入の仕組み（Payment モデル）がまだないため取得しない（画面側で「購入はまだありません」と表示される）。
 */
final class ShowAction
{
    public function __invoke(MeetingPack $plan): MeetingPack
    {
        return $plan->load(['createdBy', 'updatedBy']);
    }
}
