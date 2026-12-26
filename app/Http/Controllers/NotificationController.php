<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\UseCases\Notification\IndexAction;
use App\UseCases\Notification\MarkAllAsReadAction;
use App\UseCases\Notification\MarkAsReadAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

/**
 * 通知一覧と既読化の Controller（受講生・コーチ・管理者の全ロール共通）。
 * ルートの {notification} と、メソッドの引数 DatabaseNotification $notification の名前を合わせて、
 * URL の id から通知を探す（ルートモデルバインディング。見つからなければ 404）。
 */
class NotificationController extends Controller
{
    /**
     * 通知一覧。ログインユーザー宛の通知だけを表示する。
     * ?tab= は FormRequest でチェックしない（決まった値以外でもエラーにせず、全件として表示するため）。
     */
    public function index(Request $request, IndexAction $action): View
    {
        $user = $request->user();
        $tab = IndexAction::normalizeTab($request->query('tab'));

        return view('notifications.index', [
            'notifications' => $action($user, $tab),
            // タブの下線の位置。そろえた後の値を渡すので、おかしな値のときも「全件」に下線が付く
            'tab' => $tab,
            // 見出しの未読件数は、表示中のタブに関係なく、自分宛の未読すべての件数
            'unreadCount' => $user->unreadNotifications()->count(),
        ]);
    }

    /** 1件既読にして、関連する画面へ移動する。他人宛の通知なら Policy で 403 にする（既読にはならない） */
    public function markAsRead(DatabaseNotification $notification, MarkAsReadAction $action): RedirectResponse
    {
        $this->authorize('markAsRead', $notification);

        return redirect()->to($action($notification));
    }

    /** 自分宛の未読をすべて既読にして、通知一覧に戻る */
    public function markAllAsRead(Request $request, MarkAllAsReadAction $action): RedirectResponse
    {
        $action($request->user());

        return redirect()
            ->route('notifications.index')
            ->with('success', 'すべての通知を既読にしました。');
    }
}
