<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\NotificationTestHelpers;
use Tests\TestCase;

/**
 * 通知一覧（GET /notifications）を検証する Feature テスト。
 * 見られるユーザー・自分宛だけが出ること・並び順・ページ移動・タブ・未読件数を確認する。
 */
class IndexTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    // ---------- 見られるユーザー ----------

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }

    /** 受講生・コーチは、自分宛の通知を一覧で見られる */
    public function test_student_and_coach_can_view_own_notifications(): void
    {
        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->createNotificationFor($user, ['title' => $user->role->value.'宛の通知']);

            $this->actingAs($user)->get(route('notifications.index'))
                ->assertOk()
                ->assertSee($user->role->value.'宛の通知');
        }
    }

    /** 管理者も一覧を開ける。管理者宛の通知はないため「通知はありません」と表示される */
    public function test_admin_can_open_index_and_sees_empty_state(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('通知はありません');
    }

    /** 卒業した受講生も、過去の通知を見られる（active-learning を付けていないため） */
    public function test_graduated_student_can_view_past_notifications(): void
    {
        $graduated = User::factory()->student()->graduated()->create();
        $this->createNotificationFor($graduated, ['title' => '卒業前に届いた通知']);

        $this->actingAs($graduated)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('卒業前に届いた通知');
    }

    /** 他人宛の通知は一覧に出ない */
    public function test_others_notifications_are_not_listed(): void
    {
        $student = User::factory()->student()->create();
        $other = User::factory()->student()->create();
        $this->createNotificationFor($student, ['title' => '自分宛の通知']);
        $this->createNotificationFor($other, ['title' => '他人宛の通知']);

        $this->actingAs($student)->get(route('notifications.index'))
            ->assertSee('自分宛の通知')
            ->assertDontSee('他人宛の通知');
    }

    // ---------- 並び順・ページ移動 ----------

    public function test_notifications_are_ordered_newest_first(): void
    {
        $student = User::factory()->student()->create();
        $old = $this->createNotificationFor($student, createdAt: now()->subDays(2));
        $new = $this->createNotificationFor($student, createdAt: now());
        $middle = $this->createNotificationFor($student, createdAt: now()->subDay());

        $response = $this->actingAs($student)->get(route('notifications.index'));

        $this->assertSame([$new->id, $middle->id, $old->id], $this->notificationIds($response));
    }

    /** 1 ページ 20 件。21 件目は 2 ページ目に出る */
    public function test_index_is_paginated_by_20(): void
    {
        $student = User::factory()->student()->create();
        for ($i = 0; $i < 21; $i++) {
            $this->createNotificationFor($student, createdAt: now()->subMinutes($i));
        }

        $this->actingAs($student);

        $this->assertCount(20, $this->notificationIds($this->get(route('notifications.index'))));
        $this->assertCount(1, $this->notificationIds($this->get(route('notifications.index', ['page' => 2]))));
    }

    // ---------- タブ ----------

    /** 「未読のみ」タブでは、未読の通知だけが出る */
    public function test_unread_tab_lists_only_unread_notifications(): void
    {
        $student = User::factory()->student()->create();
        $unread = $this->createNotificationFor($student);
        $this->createNotificationFor($student, read: true);

        $response = $this->actingAs($student)->get(route('notifications.index', ['tab' => 'unread']));

        $this->assertSame([$unread->id], $this->notificationIds($response));
        $this->assertSame('unread', $response->viewData('tab'));
    }

    /** 「全件」タブ（未指定も同じ）では、既読・未読の両方が出る */
    public function test_all_tab_lists_read_and_unread_notifications(): void
    {
        $student = User::factory()->student()->create();
        $this->createNotificationFor($student);
        $this->createNotificationFor($student, read: true);

        $this->actingAs($student);

        $this->assertCount(2, $this->notificationIds($this->get(route('notifications.index', ['tab' => 'all']))));
        $this->assertCount(2, $this->notificationIds($this->get(route('notifications.index'))));
    }

    /** 決まった値以外の ?tab= は、エラーにせず「全件」として表示する（配列で送られた場合も同じ） */
    public function test_invalid_tab_falls_back_to_all(): void
    {
        $student = User::factory()->student()->create();
        $this->createNotificationFor($student);
        $this->createNotificationFor($student, read: true);

        $this->actingAs($student);

        foreach (['/notifications?tab=foo', '/notifications?tab[]=unread'] as $url) {
            $response = $this->get($url)->assertOk();

            $this->assertCount(2, $this->notificationIds($response));
            $this->assertSame('all', $response->viewData('tab'));
        }
    }

    /** ページを移動しても、タブ（?tab=unread）を引き継ぐ */
    public function test_pagination_links_keep_tab(): void
    {
        $student = User::factory()->student()->create();
        for ($i = 0; $i < 21; $i++) {
            $this->createNotificationFor($student);
        }

        $response = $this->actingAs($student)->get(route('notifications.index', ['tab' => 'unread']));

        $this->assertStringContainsString('tab=unread', $response->viewData('notifications')->url(2));
    }

    // ---------- 未読件数・全件既読ボタン ----------

    /** 見出しの未読件数は、表示中のタブに関係なく、自分宛の未読すべての件数 */
    public function test_unread_count_is_same_on_every_tab(): void
    {
        $student = User::factory()->student()->create();
        $this->createNotificationFor($student);
        $this->createNotificationFor($student);
        $this->createNotificationFor($student, read: true);
        $this->createNotificationFor(User::factory()->student()->create());

        $this->actingAs($student);

        foreach (['all', 'unread'] as $tab) {
            $this->assertSame(2, $this->get(route('notifications.index', ['tab' => $tab]))->viewData('unreadCount'));
        }
    }

    /** 未読があるときだけ「全件既読にする」ボタンが出る */
    public function test_mark_all_button_is_shown_only_when_unread_exists(): void
    {
        $student = User::factory()->student()->create();
        $this->createNotificationFor($student, read: true);

        $this->actingAs($student);

        $this->get(route('notifications.index'))->assertDontSee('全件既読にする');

        $this->createNotificationFor($student);

        $this->get(route('notifications.index'))->assertSee('全件既読にする');
    }

    /** 画面に渡した通知の id を、表示される順に取り出す */
    private function notificationIds(TestResponse $response): array
    {
        return $response->viewData('notifications')->getCollection()->pluck('id')->all();
    }
}
