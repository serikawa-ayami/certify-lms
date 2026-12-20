<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\User;
use App\Policies\DatabaseNotificationPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 通知の認可（表②：通知の持ち主ごとにできる操作）のテスト。
 * 1件既読は、自分宛の通知なら許可、他人宛の通知なら拒否されることを確かめる。
 */
class DatabaseNotificationPolicyTest extends TestCase
{
    use RefreshDatabase;

    /** 受講生・コーチ・管理者のだれでも、自分宛の通知は既読にできる */
    public function test_user_can_mark_own_notification_as_read(): void
    {
        $users = [
            User::factory()->student()->create(),
            User::factory()->coach()->create(),
            User::factory()->admin()->create(),
        ];

        foreach ($users as $user) {
            $notification = $this->createNotificationFor($user);

            $this->assertTrue((new DatabaseNotificationPolicy)->markAsRead($user, $notification));
        }
    }

    /** 他人宛の通知は既読にできない（同じロール同士でも、別のロールでも拒否される） */
    public function test_user_cannot_mark_others_notification_as_read(): void
    {
        $student = User::factory()->student()->create();
        $otherStudent = User::factory()->student()->create();
        $coach = User::factory()->coach()->create();
        $admin = User::factory()->admin()->create();

        $notification = $this->createNotificationFor($student);
        $policy = new DatabaseNotificationPolicy;

        $this->assertFalse($policy->markAsRead($otherStudent, $notification));
        $this->assertFalse($policy->markAsRead($coach, $notification));
        $this->assertFalse($policy->markAsRead($admin, $notification));
    }

    /** テスト用に、指定したユーザー宛の通知を1件作る */
    private function createNotificationFor(User $user): DatabaseNotification
    {
        return $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'Tests\\DummyNotification',
            'data' => [
                'title' => 'テスト通知',
                'message' => 'テスト用の通知です',
                'notification_type' => 'chat_message_received',
                'url' => '/dashboard',
            ],
        ]);
    }
}
