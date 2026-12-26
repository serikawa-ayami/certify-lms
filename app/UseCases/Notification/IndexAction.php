<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * 通知一覧に表示する、ログインユーザー宛の通知を取得する。
 * - 取り出すのは自分宛の通知だけ（他人の通知は一覧に出ない）
 * - タブ：all（全件）/ unread（未読のみ）。決まった値以外は all として扱う（エラーにしない）
 * - 並び順：新しい順（Laravel の notifications() は最初から latest() になっている）
 * - 1 ページ 20 件。ページを移動してもタブ（?tab=）を引き継ぐ
 */
final class IndexAction
{
    /** タブの値として受け付けるもの */
    public const TABS = ['all', 'unread'];

    /** タブが指定されていない・決まった値以外のときに使う値 */
    public const DEFAULT_TAB = 'all';

    /**
     * URL の ?tab= を、決まった値（all / unread）にそろえる。
     * 文字列以外（?tab[]=x のような配列）や決まった値以外は、全件（all）として扱う。
     */
    public static function normalizeTab(mixed $tab): string
    {
        return is_string($tab) && in_array($tab, self::TABS, true) ? $tab : self::DEFAULT_TAB;
    }

    public function __invoke(User $user, string $tab, int $perPage = 20): LengthAwarePaginator
    {
        // unreadNotifications() は notifications() に「read_at が null（未読）」の条件を足したもの
        $query = $tab === 'unread'
            ? $user->unreadNotifications()
            : $user->notifications();

        return $query->paginate($perPage)->withQueryString();
    }
}
