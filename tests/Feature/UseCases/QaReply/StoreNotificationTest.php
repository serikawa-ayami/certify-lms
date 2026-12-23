<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\QaReply;

use App\Enums\UserStatus;
use App\Models\QaThread;
use App\Models\User;
use App\Notifications\QaReply\QaReplyReceivedNotification;
use App\UseCases\QaReply\StoreAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

/**
 * 質問掲示板の回答の投稿で、スレッドを立てた受講生に通知が届くことを確認する（S-B-04）。
 * 受け取る人・送らない場合・通知の中身（data）・メールの中身・メールが失敗したときを確認する。
 */
class StoreNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $questioner;

    private QaThread $thread;

    protected function setUp(): void
    {
        parent::setUp();

        $this->questioner = User::factory()->student()->create(['name' => '山田 花子']);
        $this->thread = QaThread::factory()->for($this->questioner)->create(['title' => '過去問の3問目の解き方がわかりません']);
    }

    /** コーチが回答すると、スレッドを立てた受講生に通知が届く（回答したコーチには届かない） */
    public function test_questioner_is_notified_when_coach_replies(): void
    {
        Notification::fake();

        $coach = User::factory()->coach()->create();

        $this->reply($coach);

        Notification::assertSentTo($this->questioner, QaReplyReceivedNotification::class);
        Notification::assertNotSentTo($coach, QaReplyReceivedNotification::class);
    }

    /** ほかの受講生が回答したときも、スレッドを立てた受講生に届く */
    public function test_questioner_is_notified_when_other_student_replies(): void
    {
        Notification::fake();

        $this->reply(User::factory()->student()->create());

        Notification::assertSentTo($this->questioner, QaReplyReceivedNotification::class);
    }

    /** 自分のスレッドに自分で回答したときは、だれにも届かない */
    public function test_no_notification_when_questioner_replies_to_own_thread(): void
    {
        Notification::fake();

        $this->reply($this->questioner);

        Notification::assertNothingSent();
    }

    /** スレッドを立てた人が卒業していたら届かない */
    public function test_graduated_questioner_is_not_notified(): void
    {
        Notification::fake();

        $this->questioner->update(['status' => UserStatus::Graduated]);

        $this->reply(User::factory()->coach()->create());

        Notification::assertNothingSent();
    }

    /** スレッドを立てた人が退会（論理削除）していたら、エラーにならず、だれにも届かない。回答は保存される */
    public function test_deleted_questioner_is_not_notified_and_reply_is_saved(): void
    {
        Notification::fake();

        $this->questioner->update(['status' => UserStatus::Withdrawn]);
        $this->questioner->delete();

        $this->reply(User::factory()->coach()->create());

        Notification::assertNothingSent();
        $this->assertDatabaseHas('qa_replies', ['qa_thread_id' => $this->thread->id, 'body' => '回答の本文']);
    }

    /** 保存されるアプリ内通知の中身（タイトル・質問のタイトル・種別・移動先） */
    public function test_database_notification_has_expected_data(): void
    {
        $this->reply(User::factory()->coach()->create(['name' => '佐藤 太郎']));

        $notification = $this->questioner->notifications()->first();

        $this->assertNotNull($notification);
        $this->assertSame([
            'title' => '佐藤 太郎さんがあなたの質問に回答しました',
            'message' => '過去問の3問目の解き方がわかりません',
            'notification_type' => 'qa_reply_received',
            'url' => route('qa-board.show', $this->thread),
        ], $notification->data);
    }

    /** メールの件名・本文・ボタン */
    public function test_mail_has_expected_content(): void
    {
        Notification::fake();

        $this->reply(User::factory()->coach()->create(['name' => '佐藤 太郎']));

        Notification::assertSentTo($this->questioner, QaReplyReceivedNotification::class, function ($notification) {
            $mail = $notification->toMail($this->questioner);

            return $mail->subject === '佐藤 太郎さんがあなたの質問に回答しました'
                && in_array('過去問の3問目の解き方がわかりません', $mail->introLines, true)
                && $mail->actionUrl === route('qa-board.show', $this->thread);
        });
    }

    /** メールの送信に失敗しても、回答は保存され、アプリ内通知も残る */
    public function test_reply_is_saved_even_if_mail_fails(): void
    {
        $this->mock(MailChannel::class, function ($mock): void {
            $mock->shouldReceive('send')->andThrow(new RuntimeException('メールサーバーに接続できない'));
        });

        $this->reply(User::factory()->coach()->create());

        $this->assertDatabaseHas('qa_replies', ['qa_thread_id' => $this->thread->id, 'body' => '回答の本文']);
        $this->assertSame(1, $this->questioner->notifications()->count());
    }

    private function reply(User $author): void
    {
        app(StoreAction::class)($this->thread, $author, ['body' => '回答の本文']);
    }
}
