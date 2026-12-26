<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 業務イベント（チャット・質問掲示板の回答・面談の予約／キャンセル）の通知を、受け取る人へ送る共通の係。
 * 送るときのルールをここ1か所にまとめ、どの機能から送っても同じルールになるようにする。
 *
 * 1. 送らない人を外す
 *    - 管理者（管理者向けの通知はこのチケットのスコープ外）
 *    - 受講中（in_progress）以外の人（招待中・卒業・退会。卒業した人は移動先を開けず、退会した人にはメールが届かないため）
 *    - 操作した本人（$actor を渡したとき。チャット・質問掲示板では自分の操作で自分に通知を送らない）
 *    - 退会して論理削除された人（関連から null で渡ってくる）
 * 2. 呼び出し元の保存（トランザクション）が確定してから送る（DB::afterCommit）
 *    - 保存が取り消されたのに通知だけ届く、ということを防ぐ
 *    - トランザクションの外から呼ばれたときは、その場ですぐ送る（Laravel の afterCommit の動き）
 * 3. 1人ずつ送り、失敗しても止めない
 *    - 通知クラスの via() は ['database', 'mail'] の順。アプリ内通知を先に保存するので、メールが失敗してもアプリ内通知は残る
 *    - メールの送信などで失敗したら、ログに記録して次の人へ進む（リトライはしない。送信は1回だけ）
 *    - 呼び出し元の操作（チャットの送信など）は成功のままにする
 */
final class UserNotificationService
{
    /**
     * @param iterable<User|null> $recipients 受け取る候補の人（送らない人は、ここで外す）
     * @param User|null $actor 操作した本人。渡すと、その人には送らない（面談のように本人にも送る場合は null）
     */
    public function send(iterable $recipients, Notification $notification, ?User $actor = null): void
    {
        $targets = collect($recipients)
            ->filter(fn ($user) => $user instanceof User && $this->canReceive($user, $actor))
            ->unique('id')
            ->values();

        if ($targets->isEmpty()) {
            return;
        }

        DB::afterCommit(function () use ($targets, $notification): void {
            foreach ($targets as $user) {
                try {
                    $user->notify($notification);
                } catch (Throwable $e) {
                    // ログに記録するだけで、例外は投げ直さない（元の操作と、ほかの人への通知を止めないため）
                    report($e);
                }
            }
        });
    }

    /** 通知を受け取れる人か（管理者でない・受講中・操作した本人でない） */
    private function canReceive(User $user, ?User $actor): bool
    {
        return $user->role !== UserRole::Admin
            && $user->status === UserStatus::InProgress
            && ($actor === null || $user->id !== $actor->id);
    }
}
