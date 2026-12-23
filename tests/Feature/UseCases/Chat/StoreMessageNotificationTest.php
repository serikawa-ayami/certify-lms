<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Chat;

use App\Events\ChatMessageSent;
use App\Models\ChatMember;
use App\Models\ChatRoom;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\Chat\ChatMessageReceivedNotification;
use App\UseCases\Chat\StoreMessageAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

/**
 * チャットのメッセージ送信で、ほかの参加者に通知が届くことを確認する（S-B-04）。
 * 受け取る人・通知の中身（data）・メールの中身・メールが失敗したときを確認する。
 */
class StoreMessageNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $coach;

    private ChatRoom $room;

    protected function setUp(): void
    {
        parent::setUp();

        // Pusher には実際に送らない（このテストでは通知だけを確認する）
        Event::fake([ChatMessageSent::class]);

        $this->student = User::factory()->student()->create(['name' => '山田 花子']);
        $this->coach = User::factory()->coach()->create(['name' => '佐藤 太郎']);
        $enrollment = Enrollment::factory()->for($this->student)->create();
        $this->room = ChatRoom::factory()->for($enrollment)->create();

        foreach ([$this->student, $this->coach] as $user) {
            ChatMember::factory()->create(['chat_room_id' => $this->room->id, 'user_id' => $user->id]);
        }
    }

    /** 受講生が送ると、コーチに通知が届き、送った受講生には届かない */
    public function test_other_members_are_notified_but_sender_is_not(): void
    {
        Notification::fake();

        $this->sendMessage($this->student, 'こんにちは');

        Notification::assertSentTo($this->coach, ChatMessageReceivedNotification::class);
        Notification::assertNotSentTo($this->student, ChatMessageReceivedNotification::class);
    }

    /** コーチが送ると、受講生に通知が届く */
    public function test_student_is_notified_when_coach_sends(): void
    {
        Notification::fake();

        $this->sendMessage($this->coach, 'ご質問ありがとうございます');

        Notification::assertSentTo($this->student, ChatMessageReceivedNotification::class);
        Notification::assertNotSentTo($this->coach, ChatMessageReceivedNotification::class);
    }

    /** 卒業した参加者・退会して論理削除された参加者には届かない（エラーにもならない） */
    public function test_graduated_and_deleted_members_are_not_notified(): void
    {
        Notification::fake();

        $graduatedCoach = User::factory()->coach()->graduated()->create();
        $deletedCoach = User::factory()->coach()->withdrawn()->create();
        foreach ([$graduatedCoach, $deletedCoach] as $user) {
            ChatMember::factory()->create(['chat_room_id' => $this->room->id, 'user_id' => $user->id]);
        }
        $deletedCoach->delete();

        $this->sendMessage($this->student, 'こんにちは');

        Notification::assertSentTo($this->coach, ChatMessageReceivedNotification::class);
        Notification::assertNotSentTo([$graduatedCoach, $deletedCoach], ChatMessageReceivedNotification::class);
    }

    /** 保存されるアプリ内通知の中身（タイトル・本文の先頭 50 文字・種別・移動先）。全角 60 文字の本文は、50 文字＋「…」になる */
    public function test_database_notification_has_expected_data(): void
    {
        $body = str_repeat('あ', 60);

        $this->sendMessage($this->student, $body);

        $notification = $this->coach->notifications()->first();

        $this->assertNotNull($notification);
        $this->assertSame([
            'title' => '山田 花子さんからチャットが届きました',
            'message' => str_repeat('あ', 50).'…',
            'notification_type' => 'chat_message_received',
            'url' => route('chat.show', $this->room),
        ], $notification->data);
        $this->assertNull($notification->read_at);
    }

    /** 50 文字ちょうどの本文は、そのまま（「…」を付けない） */
    public function test_message_of_exactly_50_chars_is_not_cut(): void
    {
        $body = str_repeat('あ', 50);

        $this->sendMessage($this->student, $body);

        $this->assertSame($body, $this->coach->notifications()->first()->data['message']);
    }

    /** メールの件名・本文・ボタン・署名 */
    public function test_mail_has_expected_content(): void
    {
        Notification::fake();

        $this->sendMessage($this->student, 'テキストの3章がわかりません');

        Notification::assertSentTo($this->coach, ChatMessageReceivedNotification::class, function ($notification) {
            $mail = $notification->toMail($this->coach);

            return $mail->subject === '山田 花子さんからチャットが届きました'
                && in_array('テキストの3章がわかりません', $mail->introLines, true)
                && $mail->actionText === '確認する'
                && $mail->actionUrl === route('chat.show', $this->room)
                && $mail->salutation === 'Certify LMS 運営チーム';
        });
    }

    /** メールの送信に失敗しても、チャットは保存され、アプリ内通知も残る */
    public function test_message_is_saved_even_if_mail_fails(): void
    {
        $this->mock(MailChannel::class, function ($mock): void {
            $mock->shouldReceive('send')->andThrow(new RuntimeException('メールサーバーに接続できない'));
        });

        $this->sendMessage($this->student, 'こんにちは');

        $this->assertDatabaseHas('chat_messages', ['chat_room_id' => $this->room->id, 'body' => 'こんにちは']);
        $this->assertSame(1, $this->coach->notifications()->count());
    }

    private function sendMessage(User $sender, string $body): void
    {
        app(StoreMessageAction::class)($sender, $this->room, ['body' => $body]);
    }
}
