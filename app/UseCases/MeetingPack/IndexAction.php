<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Models\MeetingPack;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * 面談パック管理の一覧を、検索条件つきで取得する。
 * - キーワード：SKU 名（name）の部分一致。説明は検索しない。未入力なら絞り込まない
 * - 状態：下書き / 公開中 / アーカイブ のどれか。未選択なら絞り込まない
 * - キーワードと状態は AND（両方に当てはまるもの）でつなぐ
 * - 並び順：並び順（sort_order）の小さい順 → 同じなら作成日時の新しい順（受講生の購入画面と同じ順番）
 * - 1 ページ 20 件。ページを移動しても検索条件を引き継ぐ
 */
final class IndexAction
{
    public function __invoke(
        ?string $keyword = null,
        ?string $status = null,
        int $perPage = 20,
    ): LengthAwarePaginator {
        $query = MeetingPack::query();

        if ($keyword !== null && $keyword !== '') {
            $query->where('name', 'LIKE', '%'.$keyword.'%');
        }

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        return $query
            ->ordered()
            ->paginate($perPage)
            ->withQueryString();
    }
}
