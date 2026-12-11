<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\UserStatus;
use App\Models\Plan;

/**
 * プラン管理の詳細を取得する。
 * - 作成者・最終更新者の名前を、まとめて取得しておく
 * - 受講者一覧（users）：「招待中」「受講中」の人だけを読み込む（卒業・退会した人は出さない）。
 *   画面の受講者数（show 115行目 $plan->users->count()）と受講者一覧（135行目）は、どちらもここで読み込んだ users を使う
 * - 受講者一覧の並び順：受講中 → 招待中、同じ状態の中では作成日時（招待した日時）の新しい順
 *   （管理者が普段使う「ユーザー管理」一覧 User/IndexAction と同じ並び方）
 */
final class ShowAction
{
    public function __invoke(Plan $plan): Plan
    {
        return $plan->load([
            'createdBy',
            'updatedBy',
            'users' => fn ($q) => $q
                ->whereIn('status', [UserStatus::InProgress->value, UserStatus::Invited->value])
                // 状態の並び順をはっきり書く（アルファベット順に頼らない）。受講中を 1 番目、招待中を 2 番目にする
                ->orderByRaw('CASE status WHEN ? THEN 1 WHEN ? THEN 2 ELSE 3 END', [
                    UserStatus::InProgress->value,
                    UserStatus::Invited->value,
                ])
                ->orderByDesc('created_at'),
        ]);
    }
}
