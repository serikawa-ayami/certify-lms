<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\MeetingQuotaTransactionType;
use App\Enums\MeetingStatus;
use App\Models\ChatMember;
use App\Models\ChatMessage;
use App\Models\Meeting;
use App\Models\MeetingQuotaTransaction;
use App\Models\QaReply;
use App\Models\User;
use App\Notifications\Chat\ChatMessageReceivedNotification;
use App\Notifications\Meeting\MeetingCanceledNotification;
use App\Notifications\Meeting\MeetingReservedNotification;
use App\Notifications\QaReply\QaReplyReceivedNotification;
use App\Notifications\UserEventNotification;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * 開発用 通知シーダー（S-B-04）。通知一覧・ページ移動・タブ・クリックでの移動を画面で確認するための初期データを入れる。
 *
 * 1. 固定の受講生（student@certify-lms.test）とコーチ（coach@certify-lms.test）に、通知を 25 件ずつ入れる。
 *    1 ページ 20 件なので、2 ページ目ができる。
 *    - 受講生：チャット・質問掲示板の回答・面談の予約・面談のキャンセルの 4 種類
 *    - コーチ：チャット・面談の予約・面談のキャンセルの 3 種類（コーチは質問を立てないため、回答の通知はない）
 * 2. 通知の中身は、本番で使う通知クラスの toArray() で作る。本番で届く通知と同じ文面になり、
 *    移動先（url）は初期データにある本物のチャットルーム・質問・面談を指すので、クリックで実際に移動できる。
 * 3. notify() は使わず、通知テーブルに直接保存する。notify() だとメールも送られ、mailpit に 50 通届いてしまうため。
 * 4. 作成日時を 1 件ずつずらし（新しい順に並ぶことを確認するため）、3 件に 1 件を未読、残りを既読にする。
 * 5. 固定の受講生には、もともとキャンセルされた面談がないため、ここで 1 件作る（コーチがキャンセルしたもの）。
 *    MentoringSeeder と同じく、面談回数の消費と返却の記録も入れる（残りの面談回数が変わらないようにするため）。
 *
 * 依存順序: UserSeeder → EnrollmentSeeder → MentoringSeeder → ChatSeeder → QaBoardSeeder → 本 Seeder。
 */
final class NotificationSeeder extends Seeder
{
    /** 1 人あたりの通知の件数（1 ページ 20 件なので、2 ページ目ができる数） */
    private const NOTIFICATIONS_PER_USER = 25;

    public function run(): void
    {
        $student = User::query()->where('email', 'student@certify-lms.test')->first();
        $coach = User::query()->where('email', 'coach@certify-lms.test')->first();

        if ($student !== null) {
            $this->seedFor($student, $this->notificationsForStudent($student));
        }

        if ($coach !== null) {
            $this->seedFor($coach, $this->notificationsForCoach($coach));
        }
    }

    /**
     * 受講生に届く通知の元（4 種類）。初期データがない種類は入れない。
     *
     * @return list<UserEventNotification>
     */
    private function notificationsForStudent(User $student): array
    {
        $notifications = [];

        // チャット：自分が参加しているルームで、自分以外（担当コーチ）が送ったメッセージ
        $message = $this->latestMessageFromOthers($student);
        if ($message !== null) {
            $notifications[] = new ChatMessageReceivedNotification($message, $message->sender);
        }

        // 質問掲示板の回答：自分が立てたスレッドに、自分以外が付けた回答
        $reply = QaReply::query()
            ->whereHas('thread', fn ($q) => $q->where('user_id', $student->id))
            ->where('user_id', '!=', $student->id)
            ->with(['thread', 'user'])
            ->latest()
            ->first();
        if ($reply !== null) {
            $notifications[] = new QaReplyReceivedNotification($reply->thread, $reply->user);
        }

        // 面談の予約：自分の予約済みの面談
        $reserved = Meeting::query()
            ->where('student_id', $student->id)
            ->where('status', MeetingStatus::Reserved->value)
            ->first();
        if ($reserved !== null) {
            $notifications[] = new MeetingReservedNotification($reserved);

            // 面談のキャンセル：固定の受講生にはキャンセルされた面談がないため、予約済みの面談と同じコーチ・受講登録で 1 件作る
            $notifications[] = new MeetingCanceledNotification($this->createCanceledMeetingFor($reserved));
        }

        return $notifications;
    }

    /**
     * コーチに届く通知の元（3 種類）。初期データがない種類は入れない。
     *
     * @return list<UserEventNotification>
     */
    private function notificationsForCoach(User $coach): array
    {
        $notifications = [];

        $message = $this->latestMessageFromOthers($coach);
        if ($message !== null) {
            $notifications[] = new ChatMessageReceivedNotification($message, $message->sender);
        }

        $reserved = Meeting::query()
            ->where('coach_id', $coach->id)
            ->where('status', MeetingStatus::Reserved->value)
            ->with('student')
            ->first();
        if ($reserved !== null) {
            $notifications[] = new MeetingReservedNotification($reserved);
        }

        // 面談のキャンセル：受講生がキャンセルしたもの・コーチ自身がキャンセルしたものの両方があれば、どちらも使う
        $canceledMeetings = Meeting::query()
            ->where('coach_id', $coach->id)
            ->where('status', MeetingStatus::Canceled->value)
            ->whereNotNull('canceled_by_user_id')
            ->get()
            ->unique(fn (Meeting $meeting) => $meeting->canceled_by_user_id === $coach->id);
        foreach ($canceledMeetings as $canceled) {
            $notifications[] = new MeetingCanceledNotification($canceled);
        }

        return $notifications;
    }

    /** そのユーザーが参加しているチャットルームで、ほかの人が送った一番新しいメッセージ */
    private function latestMessageFromOthers(User $user): ?ChatMessage
    {
        return ChatMessage::query()
            ->whereIn('chat_room_id', ChatMember::query()->where('user_id', $user->id)->select('chat_room_id'))
            ->where('sender_user_id', '!=', $user->id)
            ->with('sender')
            ->latest()
            ->first();
    }

    /**
     * 固定の受講生用に、コーチがキャンセルした過去の面談を 1 件作る。
     * MentoringSeeder と同じく、面談回数の消費（-1）と返却（+1）の記録も入れ、残りの面談回数は変わらないようにする。
     */
    private function createCanceledMeetingFor(Meeting $reserved): Meeting
    {
        $scheduledAt = now()->startOfDay()->subDays(35)->setTime(15, 0);

        $canceled = Meeting::factory()
            ->canceled()
            ->forCoach($reserved->coach)
            ->forStudent($reserved->student)
            ->forEnrollment($reserved->enrollment)
            ->create([
                'scheduled_at' => $scheduledAt,
                'topic' => '模試の結果を見ながら、今後の学習計画を相談したいです',
                'canceled_at' => $scheduledAt->copy()->subDay(),
                'canceled_by_user_id' => $reserved->coach_id,
            ]);

        $consumed = MeetingQuotaTransaction::create([
            'user_id' => $reserved->student_id,
            'type' => MeetingQuotaTransactionType::Consumed->value,
            'amount' => -1,
            'related_meeting_id' => $canceled->id,
            'occurred_at' => $scheduledAt->copy()->subDays(3),
        ]);
        $canceled->update(['meeting_quota_transaction_id' => $consumed->id]);

        MeetingQuotaTransaction::create([
            'user_id' => $reserved->student_id,
            'type' => MeetingQuotaTransactionType::Refunded->value,
            'amount' => 1,
            'related_meeting_id' => $canceled->id,
            'occurred_at' => $canceled->canceled_at,
        ]);

        return $canceled;
    }

    /**
     * 通知の元を順番にくり返し使って、1 人あたり 25 件を通知テーブルに直接保存する。
     * 新しいものから 7 時間ずつ古くし、3 件に 1 件（0・3・6…件目）を未読、残りを既読にする。
     *
     * @param list<UserEventNotification> $notifications
     */
    private function seedFor(User $user, array $notifications): void
    {
        if ($notifications === []) {
            return;
        }

        for ($i = 0; $i < self::NOTIFICATIONS_PER_USER; $i++) {
            $notification = $notifications[$i % count($notifications)];
            $createdAt = now()->subHours($i * 7);

            $user->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => $notification::class,
                'data' => $notification->toArray($user),
                'read_at' => $i % 3 === 0 ? null : $createdAt->copy()->addHour(),
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }
    }
}
