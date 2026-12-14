<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * プラン管理の一覧（GET /admin/plans）を検証する Feature テスト。
 * 見られるユーザー・並び順・ページ移動・キーワードと状態の絞り込み・入力エラー・受講者数（数える人と N+1）を確認する。
 */
class IndexTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 見られるユーザー ----------

    public function test_admin_can_view_index(): void
    {
        $admin = User::factory()->admin()->create();
        Plan::factory()->create(['name' => '3 ヶ月プラン']);

        $response = $this->actingAs($admin)->get(route('admin.plans.index'));

        $response->assertOk();
        $response->assertSee('3 ヶ月プラン');
    }

    public function test_student_and_coach_cannot_view_index(): void
    {
        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.plans.index'))->assertForbidden();
        }
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.plans.index'))->assertRedirect(route('login'));
    }

    // ---------- 並び順・ページ移動 ----------

    public function test_plans_are_ordered_by_sort_order_then_newest_first(): void
    {
        $admin = User::factory()->admin()->create();
        $second = Plan::factory()->create(['sort_order' => 20]);
        $firstOld = Plan::factory()->create(['sort_order' => 10, 'created_at' => now()->subDay()]);
        $firstNew = Plan::factory()->create(['sort_order' => 10, 'created_at' => now()]);

        $response = $this->actingAs($admin)->get(route('admin.plans.index'));

        // 並び順の小さい順。並び順が同じ（10）なら、作成日時の新しい順
        $this->assertSame([$firstNew->id, $firstOld->id, $second->id], $this->planIds($response));
    }

    public function test_index_shows_20_plans_per_page_and_keeps_filters_on_next_page(): void
    {
        $admin = User::factory()->admin()->create();
        Plan::factory()->count(21)->published()->create(['name' => '月額プラン']);

        $response = $this->actingAs($admin)->get(route('admin.plans.index', [
            'keyword' => '月額',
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
        $match = Plan::factory()->create(['name' => 'お試しプラン', 'description' => '説明']);
        // 説明にキーワードがあっても、プラン名になければ表示されない
        Plan::factory()->create(['name' => '6 ヶ月プラン', 'description' => 'お試しにおすすめ']);

        $response = $this->actingAs($admin)->get(route('admin.plans.index', ['keyword' => 'お試し']));

        $this->assertSame([$match->id], $this->planIds($response));
    }

    public function test_status_filter_shows_only_matching_plans(): void
    {
        $admin = User::factory()->admin()->create();
        $draft = Plan::factory()->draft()->create();
        $published = Plan::factory()->published()->create();
        $archived = Plan::factory()->archived()->create();

        foreach (['draft' => $draft, 'published' => $published, 'archived' => $archived] as $status => $plan) {
            $response = $this->actingAs($admin)->get(route('admin.plans.index', ['status' => $status]));
            $this->assertSame([$plan->id], $this->planIds($response));
        }
    }

    public function test_no_filters_show_all_statuses(): void
    {
        $admin = User::factory()->admin()->create();
        Plan::factory()->draft()->create();
        Plan::factory()->published()->create();
        Plan::factory()->archived()->create();

        $response = $this->actingAs($admin)->get(route('admin.plans.index', ['keyword' => '', 'status' => '']));

        $this->assertCount(3, $this->planIds($response));
    }

    public function test_keyword_and_status_are_combined_with_and(): void
    {
        $admin = User::factory()->admin()->create();
        $match = Plan::factory()->published()->create(['name' => 'お試しプラン']);
        // 名前は当てはまるが、状態が違う
        Plan::factory()->draft()->create(['name' => 'お試しプラン']);
        // 状態は当てはまるが、名前が違う
        Plan::factory()->published()->create(['name' => '6 ヶ月プラン']);

        $response = $this->actingAs($admin)->get(route('admin.plans.index', [
            'keyword' => 'お試し',
            'status' => 'published',
        ]));

        $this->assertSame([$match->id], $this->planIds($response));
    }

    public function test_empty_state_is_shown_when_no_plans_match(): void
    {
        $admin = User::factory()->admin()->create();
        Plan::factory()->create(['name' => '3 ヶ月プラン']);

        $response = $this->actingAs($admin)->get(route('admin.plans.index', ['keyword' => '存在しない言葉']));

        $response->assertOk();
        $response->assertSee('該当するプランがありません');
    }

    // ---------- 受講者数 ----------

    public function test_users_count_includes_only_invited_and_in_progress_students(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->create();
        User::factory()->student()->invited()->withPlan($plan)->create();
        User::factory()->student()->inProgress()->withPlan($plan)->create();
        // 卒業・退会した人にも plan_id は残るが、受講者数には入れない
        User::factory()->student()->graduated()->withPlan($plan)->create();
        User::factory()->student()->withdrawn()->withPlan($plan)->create();

        $response = $this->actingAs($admin)->get(route('admin.plans.index'));

        $this->assertSame(2, $response->viewData('plans')->items()[0]->users_count);
    }

    public function test_users_count_does_not_cause_n_plus_one_queries(): void
    {
        $admin = User::factory()->admin()->create();

        // プラン 1 件のときと 5 件のときで、データベースへの問い合わせ回数が変わらないことを確かめる
        $plan = Plan::factory()->create();
        User::factory()->student()->inProgress()->withPlan($plan)->create();
        $queriesWithOnePlan = $this->countQueries(fn () => $this->actingAs($admin)->get(route('admin.plans.index')));

        Plan::factory()->count(4)->create()->each(
            fn (Plan $p) => User::factory()->student()->inProgress()->withPlan($p)->create()
        );
        $queriesWithFivePlans = $this->countQueries(fn () => $this->actingAs($admin)->get(route('admin.plans.index')));

        $this->assertSame($queriesWithOnePlan, $queriesWithFivePlans);
    }

    // ---------- 入力エラー ----------

    public function test_keyword_longer_than_100_characters_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.plans.index', ['keyword' => str_repeat('あ', 101)]));

        $response->assertSessionHasErrors(['keyword' => 'キーワード は 100 文字以内で入力してください。']);
    }

    public function test_invalid_status_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.plans.index', ['status' => 'deleted']));

        $response->assertSessionHasErrors(['status' => '選択された ステータス は無効です。']);
    }

    /**
     * 画面に渡した一覧のプラン ID を、表示順のまま取り出す。
     *
     * @return array<int, string>
     */
    private function planIds($response): array
    {
        return collect($response->viewData('plans')->items())->pluck('id')->all();
    }

    /** 渡した処理の中で、データベースへの問い合わせが何回あったかを数える */
    private function countQueries(callable $callback): int
    {
        $count = 0;
        DB::listen(function () use (&$count) {
            $count++;
        });
        $callback();

        return $count;
    }
}
