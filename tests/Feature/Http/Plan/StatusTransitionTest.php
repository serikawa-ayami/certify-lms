<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Enums\PlanStatus;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * プランの状態の切り替え（公開する / アーカイブ / 下書きへ戻す）を検証する Feature テスト。
 * 正しい状態からは切り替わり、合わない状態からは 409（元の画面に戻して error）で状態が変わらないこと、
 * アーカイブしても受講者の参照は残り、招待・延長の選択肢からは外れること、
 * 管理者以外は 403 になることを確認する。
 */
class StatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 正しい状態からの切り替え ----------

    public function test_admin_can_publish_draft_plan(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();

        $response = $this->actingAs($admin)->post(route('admin.plans.publish', $plan));

        $response->assertRedirect(route('admin.plans.show', $plan));
        $response->assertSessionHas('success', 'プランを公開しました。');
        $plan->refresh();
        $this->assertSame(PlanStatus::Published, $plan->status);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
    }

    public function test_admin_can_archive_published_plan(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->create();

        $response = $this->actingAs($admin)->post(route('admin.plans.archive', $plan));

        $response->assertRedirect(route('admin.plans.show', $plan));
        $response->assertSessionHas('success', 'プランをアーカイブしました。');
        $plan->refresh();
        $this->assertSame(PlanStatus::Archived, $plan->status);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
    }

    public function test_archiving_keeps_students_on_the_plan_and_removes_it_from_published_options(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->create();
        $invited = User::factory()->student()->invited()->withPlan($plan)->create();
        $inProgress = User::factory()->student()->inProgress()->withPlan($plan)->create();

        $this->actingAs($admin)->post(route('admin.plans.archive', $plan));

        // 受講中・招待中の人の参照（plan_id）はそのまま（チケット「受講中ユーザーの参照は維持される」）
        $this->assertSame($plan->id, $invited->refresh()->plan_id);
        $this->assertSame($plan->id, $inProgress->refresh()->plan_id);
        // 招待・延長の選択肢（既存の Plan::published()）からは外れる
        $this->assertFalse(Plan::published()->whereKey($plan->id)->exists());
    }

    public function test_admin_can_unarchive_archived_plan(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->archived()->create();

        $response = $this->actingAs($admin)->post(route('admin.plans.unarchive', $plan));

        $response->assertRedirect(route('admin.plans.show', $plan));
        $response->assertSessionHas('success', 'プランを下書きに戻しました。');
        $plan->refresh();
        $this->assertSame(PlanStatus::Draft, $plan->status);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
    }

    public function test_full_lifecycle_draft_published_archived_draft_published(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();

        // 新設 → 提供 → 終売 → 下書きに戻して → もう一度提供
        $this->actingAs($admin)->post(route('admin.plans.publish', $plan));
        $this->actingAs($admin)->post(route('admin.plans.archive', $plan));
        $this->actingAs($admin)->post(route('admin.plans.unarchive', $plan));
        $this->actingAs($admin)->post(route('admin.plans.publish', $plan));

        $this->assertSame(PlanStatus::Published, $plan->refresh()->status);
    }

    // ---------- 合わない状態からの切り替え（409） ----------

    public function test_publish_from_published_or_archived_is_rejected(): void
    {
        $this->assertRejected('publish', Plan::factory()->published(), '下書きのプランのみ公開できます。');
        $this->assertRejected('publish', Plan::factory()->archived(), '下書きのプランのみ公開できます。');
    }

    public function test_archive_from_draft_or_archived_is_rejected(): void
    {
        $this->assertRejected('archive', Plan::factory()->draft(), '公開中のプランのみアーカイブできます。');
        $this->assertRejected('archive', Plan::factory()->archived(), '公開中のプランのみアーカイブできます。');
    }

    public function test_unarchive_from_draft_or_published_is_rejected(): void
    {
        $this->assertRejected('unarchive', Plan::factory()->draft(), 'アーカイブ済みのプランのみ下書きに戻せます。');
        $this->assertRejected('unarchive', Plan::factory()->published(), 'アーカイブ済みのプランのみ下書きに戻せます。');
    }

    // ---------- 管理者以外 ----------

    public function test_student_and_coach_cannot_change_status(): void
    {
        $draft = Plan::factory()->draft()->create();
        $published = Plan::factory()->published()->create();
        $archived = Plan::factory()->archived()->create();

        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->post(route('admin.plans.publish', $draft))->assertForbidden();
            $this->actingAs($user)->post(route('admin.plans.archive', $published))->assertForbidden();
            $this->actingAs($user)->post(route('admin.plans.unarchive', $archived))->assertForbidden();
        }

        $this->assertSame(PlanStatus::Draft, $draft->refresh()->status);
        $this->assertSame(PlanStatus::Published, $published->refresh()->status);
        $this->assertSame(PlanStatus::Archived, $archived->refresh()->status);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $plan = Plan::factory()->draft()->create();

        $this->post(route('admin.plans.publish', $plan))->assertRedirect(route('login'));
        $this->assertSame(PlanStatus::Draft, $plan->refresh()->status);
    }

    /**
     * 合わない状態のプランに操作を送ると、元の画面（詳細）に戻されて error のメッセージが出て、状態が変わらないことを確かめる。
     *
     * @param string $operation publish / archive / unarchive のどれか
     * @param Factory<Plan> $factory 状態を決めたファクトリ
     * @param string $message 表示されるはずのメッセージ
     */
    private function assertRejected(string $operation, $factory, string $message): void
    {
        $admin = User::factory()->admin()->create();
        $plan = $factory->create();
        $before = $plan->status;
        $showUrl = route('admin.plans.show', $plan);

        // 詳細画面から押した想定（Handler は「元の画面」に戻すため、from で元の画面を指定する）
        $response = $this->actingAs($admin)->from($showUrl)->post(route("admin.plans.{$operation}", $plan));

        $response->assertRedirect($showUrl);
        $response->assertSessionHas('error', $message);
        $this->assertSame($before, $plan->refresh()->status);
    }
}
