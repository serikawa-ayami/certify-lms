<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\NotificationTestHelpers;
use Tests\TestCase;

/**
 * 通知の全件既読（POST /notifications/read-all）を検証する Feature テスト。
 * 自分宛の未読だけが既読になること・移動先とメッセージ・未読が0件のとき・他人の通知が変わらないことを確認する。
 */
class MarkAllAsReadTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->post(route('notifications.markAllAsRead'))->assertRedirect(route('login'));
    }

    /** 自分宛の未読がすべて既読になり、通知一覧に戻ってメッセージが出る */
    public function test_all_own_unread_notifications_are_marked_as_read(): void
    {
        $student = User::factory()->student()->create();
        $first = $this->createNotificationFor($student);
        $second = $this->createNotificationFor($student);

        $this->actingAs($student)->post(route('notifications.markAllAsRead'))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas('success', 'すべての通知を既読にしました。');

        $this->assertNotNull($first->fresh()->read_at);
        $this->assertNotNull($second->fresh()->read_at);
        $this->assertSame(0, $student->unreadNotifications()->count());
    }

    /** すでに既読の通知は、既読日時が変わらない */
    public function test_already_read_notifications_keep_read_at(): void
    {
        $coach = User::factory()->coach()->create();
        $read = $this->createNotificationFor($coach, read: true);
        $readAt = $read->fresh()->read_at;

        $this->travel(1)->hours();

        $this->actingAs($coach)->post(route('notifications.markAllAsRead'));

        $this->assertEquals($readAt, $read->fresh()->read_at);
    }

    /** 他人宛の通知は既読にならない */
    public function test_others_notifications_stay_unread(): void
    {
        $student = User::factory()->student()->create();
        $other = User::factory()->student()->create();
        $this->createNotificationFor($student);
        $othersNotification = $this->createNotificationFor($other);

        $this->actingAs($student)->post(route('notifications.markAllAsRead'));

        $this->assertNull($othersNotification->fresh()->read_at);
    }

    /** 未読が0件のときも、エラーにせず同じ動き（通知一覧に戻ってメッセージ） */
    public function test_works_when_no_unread_notifications(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('notifications.markAllAsRead'))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas('success', 'すべての通知を既読にしました。');
    }
}
