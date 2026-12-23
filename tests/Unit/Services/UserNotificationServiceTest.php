<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\User;
use App\Notifications\UserEventNotification;
use App\Services\UserNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

/**
 * 通知を送る共通の係（UserNotificationService）のテスト。
 * 送らない人を外すこと・保存が確定してから送ること・メールが失敗しても止まらないことを確認する。
 */
class UserNotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 送らない人を外す ----------

    /** 受講中の受講生・コーチには送り、管理者・招待中・卒業・退会の人には送らない */
    public function test_sends_only_to_in_progress_students_and_coaches(): void
    {
        Notification::fake();

        $student = User::factory()->student()->create();
        $coach = User::factory()->coach()->create();
        $admin = User::factory()->admin()->create();
        $invited = User::factory()->student()->invited()->create();
        $graduated = User::factory()->student()->graduated()->create();
        $withdrawn = User::factory()->coach()->withdrawn()->create();

        $notification = $this->makeNotification();
        app(UserNotificationService::class)->send(
            [$student, $coach, $admin, $invited, $graduated, $withdrawn],
            $notification,
        );

        Notification::assertSentTo([$student, $coach], $notification::class);
        Notification::assertNotSentTo([$admin, $invited, $graduated, $withdrawn], $notification::class);
    }

    /** 操作した本人（actor）を渡すと、その人には送らない */
    public function test_does_not_send_to_actor(): void
    {
        Notification::fake();

        $sender = User::factory()->student()->create();
        $coach = User::factory()->coach()->create();

        $notification = $this->makeNotification();
        app(UserNotificationService::class)->send([$sender, $coach], $notification, actor: $sender);

        Notification::assertSentTo($coach, $notification::class);
        Notification::assertNotSentTo($sender, $notification::class);
    }

    /** actor を渡さない（面談のように本人にも送る）ときは、操作した人にも送る */
    public function test_sends_to_everyone_when_actor_is_not_given(): void
    {
        Notification::fake();

        $student = User::factory()->student()->create();
        $coach = User::factory()->coach()->create();

        $notification = $this->makeNotification();
        app(UserNotificationService::class)->send([$student, $coach], $notification);

        Notification::assertSentTo([$student, $coach], $notification::class);
    }

    /** 候補に null（退会して論理削除された人）や同じ人が重なって入っていても、エラーにせず1回だけ送る */
    public function test_skips_null_and_sends_once_to_duplicated_user(): void
    {
        Notification::fake();

        $coach = User::factory()->coach()->create();

        $notification = $this->makeNotification();
        app(UserNotificationService::class)->send([null, $coach, $coach], $notification);

        Notification::assertSentToTimes($coach, $notification::class, 1);
    }

    // ---------- 保存が確定してから送る ----------

    /** 呼び出し元のトランザクションが取り消されたら、通知は送らない */
    public function test_does_not_send_when_transaction_is_rolled_back(): void
    {
        Notification::fake();

        $coach = User::factory()->coach()->create();

        try {
            DB::transaction(function () use ($coach): void {
                app(UserNotificationService::class)->send([$coach], $this->makeNotification());

                throw new RuntimeException('保存の途中で失敗した');
            });
        } catch (RuntimeException) {
            // 取り消し（ロールバック）を起こすための例外なので、ここでは何もしない
        }

        Notification::assertNothingSent();
    }

    // ---------- メールが失敗したとき ----------

    /** メールの送信が失敗しても、例外は外に出ず、アプリ内通知はすべての人に保存される */
    public function test_mail_failure_does_not_stop_and_keeps_database_notifications(): void
    {
        // メールを送る部品（MailChannel）を、必ず失敗するものに差し替える
        $this->mock(MailChannel::class, function ($mock): void {
            $mock->shouldReceive('send')->andThrow(new RuntimeException('メールサーバーに接続できない'));
        });

        $student = User::factory()->student()->create();
        $coach = User::factory()->coach()->create();

        app(UserNotificationService::class)->send([$student, $coach], $this->makeNotification());

        $this->assertSame(1, $student->notifications()->count());
        $this->assertSame(1, $coach->notifications()->count());
    }

    /** テスト用の通知（中身は固定） */
    private function makeNotification(): UserEventNotification
    {
        return new class extends UserEventNotification
        {
            public function toArray(object $notifiable): array
            {
                return [
                    'title' => 'テスト通知',
                    'message' => 'テスト用の通知です',
                    'notification_type' => 'chat_message_received',
                    'url' => 'http://localhost/dashboard',
                ];
            }
        };
    }
}
