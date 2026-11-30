<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Models\QaThread;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * 質問掲示板のスレッド一覧を取得するユースケース。
 *
 * - 見られる範囲: ロールごとに QaThread::scopeForUser で絞り込む
 * - 絞り込み: キーワード(タイトルまたは本文の部分一致)・解決状態・資格。指定された条件はすべて AND でつなぐ
 * - 並び順: 新着順(投稿日時の新しい順)。1 ページ 20 件で、ページを移動しても絞り込み条件を引き継ぐ
 * - 投稿者・資格は with、回答数は withCount でまとめて取得し、件数が増えてもクエリ数が増えないようにする
 */
final class IndexAction
{
    public function __invoke(
        User $viewer,
        ?string $keyword = null,
        ?string $status = null,
        ?string $certificationId = null,
        int $perPage = 20,
    ): LengthAwarePaginator {
        $query = QaThread::query()
            ->forUser($viewer)
            ->with(['user', 'certification'])
            ->withCount('replies');

        if ($keyword !== null && $keyword !== '') {
            // 「タイトル または 本文」を where(function ...) で 1 つのかっこにまとめる。
            // かっこがないと、SQL では AND が OR より先に計算されるため
            // 「(見られる範囲 かつ タイトル) または (本文 かつ 資格)」のように条件が分かれてしまい、
            // 見られない資格のスレッドや、ほかの資格のスレッドまで表示されてしまう
            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'LIKE', '%'.$keyword.'%')
                    ->orWhere('body', 'LIKE', '%'.$keyword.'%');
            });
        }

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        if ($certificationId !== null && $certificationId !== '') {
            $query->where('certification_id', $certificationId);
        }

        return $query
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }
}
