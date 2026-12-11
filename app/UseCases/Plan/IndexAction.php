<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\UserStatus;
use App\Models\Plan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * プラン管理の一覧を、検索条件つきで取得する。
 * - キーワード：プラン名（name）の部分一致。説明は検索しない。未入力なら絞り込まない
 * - 状態：下書き / 公開中 / アーカイブ のどれか。未選択なら絞り込まない
 * - キーワードと状態は AND（両方に当てはまるもの）でつなぐ
 * - 並び順：並び順（sort_order）の小さい順 → 同じなら作成日時の新しい順（招待・延長の選択肢と同じ順番）
 * - 1 ページ 20 件。ページを移動しても検索条件を引き継ぐ
 * - 各プランの受講者数（users_count）：「招待中」「受講中」の人だけを数える（卒業・退会した人にも plan_id が残るため絞り込む）。
 *   withCount で、すべてのプランの受講者数を 1 回の問い合わせでまとめて数える（プランごとに数えると N+1 になるため）
 */
final class IndexAction
{
    public function __invoke(
        ?string $keyword = null,
        ?string $status = null,
        int $perPage = 20,
    ): LengthAwarePaginator {
        $query = Plan::query()
            ->withCount([
                'users' => fn ($q) => $q->whereIn('status', [
                    UserStatus::Invited->value,
                    UserStatus::InProgress->value,
                ]),
            ]);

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
