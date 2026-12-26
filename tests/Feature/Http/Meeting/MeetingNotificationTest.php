<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Meeting;

use App\Models\Certification;
use App\Models\CoachAvailability;
use App\Models\Enrollment;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\Meeting\MeetingCanceledNotification;
use App\Notifications\Meeting\MeetingReservedNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 面談の予約・キャンセルで、受講生とコーチの両方に通知が届くことを確認する（S-B-04）。
 * 受け取る人ごとのタイトル・相談内容・移動先と、予約やキャンセルが失敗したときに送られないことを確認する。
 */
class MeetingNotificationTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 予約 ----------

    /** 予約すると、受講生（予約した本人）とコーチの両方に、それぞれの文面で届く */
    public function test_reservation_notifies_student_and_coach_with_each_title(): void
    {
        [$student, $coach, $enrollment, $scheduledAt] = $this->prepareReservation();

        $this->actingAs($student)->post(route('meetings.store', $enrollment), [
            'scheduled_at' => $scheduledAt->format('Y-m-d\TH:i:s'),
            'topic' => str_repeat('あ', 60),
        ])->assertRedirect();

        $meeting = Meeting::query()->sole();
        $dateTime = $scheduledAt->format('Y/m/d H:i');

        $this->assertSame([
            'title' => "面談日時を予約しました（{$dateTime}）",
            'message' => str_repeat('あ', 50).'…',
            'notification_type' => 'meeting_reserved',
            'url' => route('meetings.show', $meeting),
        ], $student->notifications()->sole()->data);

        $this->assertSame(
            "山田 花子さんとの面談が予約されました（{$dateTime}）",
            $coach->notifications()->sole()->data['title'],
        );
    }

    /** 面談回数が足りずに予約できなかったときは、だれにも届かない */
    public function test_no_notification_when_reservation_fails(): void
    {
        Notification::fake();

        [$student, , $enrollment, $scheduledAt] = $this->prepareReservation(maxMeetings: 0);

        $this->actingAs($student)
            ->from(route('meetings.create', $enrollment))
            ->post(route('meetings.store', $enrollment), [
                'scheduled_at' => $scheduledAt->format('Y-m-d\TH:i:s'),
                'topic' => '相談したい',
            ])
            ->assertSessionHas('error');

        Notification::assertNothingSent();
    }

    /** 予約のメール（コーチ宛）の件名とボタンの移動先 */
    public function test_reservation_mail_has_expected_content(): void
    {
        Notification::fake();

        [$student, $coach, $enrollment, $scheduledAt] = $this->prepareReservation();

        $this->actingAs($student)->post(route('meetings.store', $enrollment), [
            'scheduled_at' => $scheduledAt->format('Y-m-d\TH:i:s'),
            'topic' => '相談したい',
        ]);

        $meeting = Meeting::query()->sole();

        Notification::assertSentTo($coach, MeetingReservedNotification::class, function ($notification) use ($coach, $meeting, $scheduledAt) {
            $mail = $notification->toMail($coach);

            return $mail->subject === '山田 花子さんとの面談が予約されました（'.$scheduledAt->format('Y/m/d H:i').'）'
                && in_array('相談したい', $mail->introLines, true)
                && $mail->actionUrl === route('meetings.show', $meeting);
        });
    }

    // ---------- キャンセル ----------

    /** 受講生がキャンセルすると、受講生には「キャンセルしました」、コーチには「{日時}の面談がキャンセルされました」が届く */
    public function test_cancel_by_student_notifies_both_with_each_title(): void
    {
        [$student, $coach, $meeting] = $this->prepareReservedMeeting();
        $dateTime = $meeting->scheduled_at->format('Y/m/d H:i');

        $this->actingAs($student)->post(route('meetings.cancel', $meeting))->assertRedirect();

        $this->assertSame([
            'title' => "面談をキャンセルしました（{$dateTime}）",
            'message' => '過去問の進め方を相談したい',
            'notification_type' => 'meeting_canceled',
            'url' => route('meetings.show', $meeting),
        ], $student->notifications()->sole()->data);

        $this->assertSame("{$dateTime}の面談がキャンセルされました", $coach->notifications()->sole()->data['title']);
    }

    /** コーチがキャンセルすると、コーチには「キャンセルしました」、受講生には「面談がキャンセルされました」が届く */
    public function test_cancel_by_coach_notifies_both_with_each_title(): void
    {
        [$student, $coach, $meeting] = $this->prepareReservedMeeting();
        $dateTime = $meeting->scheduled_at->format('Y/m/d H:i');

        $this->actingAs($coach)->post(route('meetings.cancel', $meeting))->assertRedirect();

        $this->assertSame("面談をキャンセルしました（{$dateTime}）", $coach->notifications()->sole()->data['title']);
        $this->assertSame("面談がキャンセルされました（{$dateTime}）", $student->notifications()->sole()->data['title']);
    }

    /** すでに始まった面談はキャンセルできず、だれにも届かない */
    public function test_no_notification_when_cancel_fails(): void
    {
        Notification::fake();

        [$student, , $meeting] = $this->prepareReservedMeeting(scheduledAt: now()->subHour()->startOfHour());

        $this->actingAs($student)
            ->from(route('meetings.show', $meeting))
            ->post(route('meetings.cancel', $meeting))
            ->assertSessionHas('error');

        Notification::assertNothingSent();
    }

    /** 通知のクラスが正しく使われている（予約は MeetingReservedNotification、キャンセルは MeetingCanceledNotification） */
    public function test_cancel_sends_canceled_notification_class(): void
    {
        Notification::fake();

        [$student, $coach, $meeting] = $this->prepareReservedMeeting();

        $this->actingAs($student)->post(route('meetings.cancel', $meeting));

        Notification::assertSentTo([$student, $coach], MeetingCanceledNotification::class);
        Notification::assertNotSentTo([$student, $coach], MeetingReservedNotification::class);
    }

    /**
     * 予約できる状態を用意する（担当コーチ・空き枠・受講登録）。
     *
     * @return array{0: User, 1: User, 2: Enrollment, 3: Carbon}
     */
    private function prepareReservation(int $maxMeetings = 3): array
    {
        $student = User::factory()->student()->inProgress()->create(['name' => '山田 花子', 'max_meetings' => $maxMeetings]);
        $admin = User::factory()->admin()->create();
        $coach = User::factory()->coach()->inProgress()->create(['meeting_url' => 'https://meet.example.com/coach-room']);
        $certification = Certification::factory()->published()->create();
        $certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
            'unassigned_at' => null,
        ]);
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '18:00:00')->create();
        $enrollment = Enrollment::factory()->for($student, 'user')->for($certification)->learning()->create();
        $scheduledAt = now()->startOfDay()->next(Carbon::MONDAY)->setTime(10, 0); // 次の月曜 10:00（未来）

        return [$student, $coach, $enrollment, $scheduledAt];
    }

    /**
     * 予約済みの面談を用意する。
     *
     * @return array{0: User, 1: User, 2: Meeting}
     */
    private function prepareReservedMeeting(?Carbon $scheduledAt = null): array
    {
        $student = User::factory()->student()->inProgress()->create(['max_meetings' => 5]);
        $coach = User::factory()->coach()->inProgress()->create();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => $scheduledAt ?? now()->addDays(3)->startOfHour(),
            'topic' => '過去問の進め方を相談したい',
        ]);

        return [$student, $coach, $meeting];
    }
}
