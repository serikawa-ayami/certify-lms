<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\NotificationTestHelpers;
use Tests\TestCase;

/**
 * 通知の1件既読（POST /notifications/{notification}/read）を検証する Feature テスト。
 * 既読になること・移動先・すでに既読の通知・他人の通知（403）・存在しない通知（404）を確認する。
 */
class MarkAsReadTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $notification = $this->createNotificationFor(User::factory()->student()->create());

        $this->post(route('notifications.markAsRead', $notification))->assertRedirect(route('login'));
        $this->assertNull($notification->fresh()->read_at);
    }

    /** 自分宛の未読の通知をクリックすると、既読になり、data の url へ移動する */
    public function test_own_notification_is_marked_as_read_and_redirects_to_url(): void
    {
        $student = User::factory()->student()->create();
        $notification = $this->createNotificationFor($student, ['url' => 'http://localhost/chat']);

        $this->actingAs($student)->post(route('notifications.markAsRead', $notification))
            ->assertRedirect('http://localhost/chat');

        $this->assertNotNull($notification->fresh()->read_at);
    }

    /** url がない通知は、既読にして通知一覧に戻る */
    public function test_notification_without_url_redirects_to_index(): void
    {
        $coach = User::factory()->coach()->create();
        $notification = $this->createNotificationFor($coach, ['url' => null]);

        $this->actingAs($coach)->post(route('notifications.markAsRead', $notification))
            ->assertRedirect(route('notifications.index'));

        $this->assertNotNull($notification->fresh()->read_at);
    }

    /** すでに既読の通知をクリックしても、既読日時は変わらず、url へ移動する */
    public function test_already_read_notification_keeps_read_at_and_redirects(): void
    {
        $student = User::factory()->student()->create();
        $notification = $this->createNotificationFor($student, ['url' => 'http://localhost/chat'], read: true);
        $readAt = $notification->fresh()->read_at;

        $this->travel(1)->hours();

        $this->actingAs($student)->post(route('notifications.markAsRead', $notification))
            ->assertRedirect('http://localhost/chat');

        $this->assertEquals($readAt, $notification->fresh()->read_at);
    }

    /** 他人宛の通知は 403 になり、既読にならない（同じロールでも、別のロールでも） */
    public function test_others_notification_is_forbidden_and_stays_unread(): void
    {
        $owner = User::factory()->student()->create();
        $notification = $this->createNotificationFor($owner);

        foreach ([User::factory()->student()->create(), User::factory()->coach()->create(), User::factory()->admin()->create()] as $other) {
            $this->actingAs($other)->post(route('notifications.markAsRead', $notification))->assertForbidden();
        }

        $this->assertNull($notification->fresh()->read_at);
    }

    /** 存在しない通知の id は 404 */
    public function test_unknown_notification_returns_404(): void
    {
        $student = User::factory()->student()->create();

        $this->actingAs($student)->post(route('notifications.markAsRead', (string) Str::uuid()))->assertNotFound();
    }
}
