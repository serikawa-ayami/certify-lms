<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * 質問掲示板のスレッドの解決状態を表す Enum。
 *
 * - Open: 未解決(投稿時の初期値 / 未解決に戻したとき)
 * - Resolved: 解決済(投稿者が「解決済にする」を押したとき)
 *
 * Open の DB の値は 'unresolved' とする。一覧の絞り込み画面(qa-thread/_filter.blade.php)の値が
 * 'unresolved' / 'resolved' のため、DB の値を同じにして、画面の値をそのまま from() で変換できるようにする。
 * ケース名 Open は、既存のコーチダッシュボード(FetchCoachDashboardAction)で使われているため変更しない。
 *
 * 「未回答 / 対応中」は状態ではなく回答数で判定するため、ここには持たない。
 */
enum QaThreadStatus: string
{
    case Open = 'unresolved';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Open => '未解決',
            self::Resolved => '解決済',
        };
    }
}
