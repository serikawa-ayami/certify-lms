<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 面談パック管理の一覧（GET /admin/meeting-packs）を検証する Feature テスト。
 * 見られるユーザー・並び順・ページ移動・キーワードと状態の絞り込み・入力エラーを確認する。
 */
class IndexTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 見られるユーザー ----------

    public function test_admin_can_view_index(): void
    {
        $admin = User::factory()->admin()->create();
        MeetingPack::factory()->create(['name' => '5 回パック']);

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index'));

        $response->assertOk();
        $response->assertSee('5 回パック');
    }

    public function test_student_and_coach_cannot_view_index(): void
    {
        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.meeting-packs.index'))->assertForbidden();
        }
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.meeting-packs.index'))->assertRedirect(route('login'));
    }

    // ---------- 並び順・ページ移動 ----------

    public function test_packs_are_ordered_by_sort_order_then_newest_first(): void
    {
        $admin = User::factory()->admin()->create();
        $second = MeetingPack::factory()->create(['sort_order' => 20]);
        $firstOld = MeetingPack::factory()->create(['sort_order' => 10, 'created_at' => now()->subDay()]);
        $firstNew = MeetingPack::factory()->create(['sort_order' => 10, 'created_at' => now()]);

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index'));

        // 並び順の小さい順。並び順が同じ（10）なら、作成日時の新しい順
        $this->assertSame([$firstNew->id, $firstOld->id, $second->id], $this->packIds($response));
    }

    public function test_index_shows_20_packs_per_page_and_keeps_filters_on_next_page(): void
    {
        $admin = User::factory()->admin()->create();
        MeetingPack::factory()->count(21)->published()->create(['name' => '回数パック']);

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', [
            'keyword' => '回数',
            'status' => 'published',
        ]));

        $response->assertOk();
        $plans = $response->viewData('plans');
        $this->assertCount(20, $plans->items());
        $this->assertSame(21, $plans->total());
        // 次のページへのリンクにも、検索条件（keyword・status）が付いている
        $this->assertStringContainsString('keyword=', $plans->nextPageUrl());
        $this->assertStringContainsString('status=published', $plans->nextPageUrl());
    }

    // ---------- 絞り込み ----------

    public function test_keyword_matches_name_only_not_description(): void
    {
        $admin = User::factory()->admin()->create();
        $match = MeetingPack::factory()->create(['name' => 'お試しパック', 'description' => '説明']);
        // 説明にキーワードがあっても、SKU 名になければ表示されない
        MeetingPack::factory()->create(['name' => '5 回パック', 'description' => 'お試しにおすすめ']);

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', ['keyword' => 'お試し']));

        $this->assertSame([$match->id], $this->packIds($response));
    }

    public function test_status_filter_shows_only_matching_packs(): void
    {
        $admin = User::factory()->admin()->create();
        $draft = MeetingPack::factory()->draft()->create();
        $published = MeetingPack::factory()->published()->create();
        $archived = MeetingPack::factory()->archived()->create();

        foreach (['draft' => $draft, 'published' => $published, 'archived' => $archived] as $status => $pack) {
            $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', ['status' => $status]));
            $this->assertSame([$pack->id], $this->packIds($response));
        }
    }

    public function test_no_filters_show_all_statuses(): void
    {
        $admin = User::factory()->admin()->create();
        MeetingPack::factory()->draft()->create();
        MeetingPack::factory()->published()->create();
        MeetingPack::factory()->archived()->create();

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', ['keyword' => '', 'status' => '']));

        $this->assertCount(3, $this->packIds($response));
    }

    public function test_keyword_and_status_are_combined_with_and(): void
    {
        $admin = User::factory()->admin()->create();
        $match = MeetingPack::factory()->published()->create(['name' => 'お試しパック']);
        // 名前は当てはまるが、状態が違う
        MeetingPack::factory()->draft()->create(['name' => 'お試しパック']);
        // 状態は当てはまるが、名前が違う
        MeetingPack::factory()->published()->create(['name' => '10 回パック']);

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', [
            'keyword' => 'お試し',
            'status' => 'published',
        ]));

        $this->assertSame([$match->id], $this->packIds($response));
    }

    public function test_empty_state_is_shown_when_no_packs_match(): void
    {
        $admin = User::factory()->admin()->create();
        MeetingPack::factory()->create(['name' => '5 回パック']);

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', ['keyword' => '存在しない言葉']));

        $response->assertOk();
        $response->assertSee('該当する面談パックがありません');
    }

    // ---------- 入力エラー ----------

    public function test_keyword_longer_than_100_characters_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', ['keyword' => str_repeat('あ', 101)]));

        $response->assertSessionHasErrors(['keyword' => 'キーワード は 100 文字以内で入力してください。']);
    }

    public function test_invalid_status_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', ['status' => 'deleted']));

        $response->assertSessionHasErrors(['status' => '選択された ステータス は無効です。']);
    }

    /**
     * 画面に渡した一覧の面談パック ID を、表示順のまま取り出す。
     *
     * @return array<int, string>
     */
    private function packIds($response): array
    {
        return collect($response->viewData('plans')->items())->pluck('id')->all();
    }
}
