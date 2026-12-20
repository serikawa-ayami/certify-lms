<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知一覧と既読化の Controller（受講生・コーチ・管理者の全ロール共通）。
 * ルートの {notification} と、メソッドの引数 DatabaseNotification $notification の名前を合わせて、
 * URL の id から通知を探す（ルートモデルバインディング）。
 *
 * ブロック1ではルートを登録するための枠だけ作り、中身はブロック2で作る。
 */
class NotificationController extends Controller
{
    /** 通知一覧（ブロック2で作る。それまでは 501 = まだ作っていない、を返す） */
    public function index()
    {
        abort(501);
    }

    /** 1件既読にして、関連する画面へ移動する（ブロック2で作る） */
    public function markAsRead(DatabaseNotification $notification)
    {
        abort(501);
    }

    /** 自分宛の未読をすべて既読にする（ブロック2で作る） */
    public function markAllAsRead()
    {
        abort(501);
    }
}
