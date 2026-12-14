<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Models\Plan;
use App\Models\User;
use App\Models\UserPlanLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * プランの削除（DELETE /admin/plans/{plan}）を検証する Feature テスト。
 * 下書きで受講者・受講履歴がないプランだけ物理削除できること、
 * 下書き以外は「下書きのプランのみ削除できます。」、受講者（卒業・退会を含む）や受講履歴があれば
 * 「このプランは受講者に紐付いているため削除できません。」で 409（元の画面に戻して error）になり残ること、
 * 管理者以外は 403 になることを確認する。
 */
class DestroyTest extends TestCase
{
    use RefreshDatabase;

    private const NOT_DRAFT_MESSAGE = '下書きのプランのみ削除できます。';

    private const IN_USE_MESSAGE = 'このプランは受講者に紐付いているため削除できません。';

    // ---------- 削除できる ----------

    public function test_admin_can_delete_draft_plan_without_students_and_is_redirected_to_index(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();

        $response = $this->actingAs($admin)->delete(route('admin.plans.destroy', $plan));

        $response->assertRedirect(route('admin.plans.index'));
        $response->assertSessionHas('success', 'プランを削除しました。');
        // 物理削除：DB の行そのものがなくなる
        $this->assertModelMissing($plan);
    }

    public function test_only_the_selected_plan_is_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $target = Plan::factory()->draft()->create();
        $other = Plan::factory()->draft()->create();

        $this->actingAs($admin)->delete(route('admin.plans.destroy', $target));

        $this->assertModelMissing($target);
        $this->assertModelExists($other);
    }

    // ---------- ① 状態で削除できない ----------

    public function test_published_and_archived_plans_cannot_be_deleted(): void
    {
        $this->assertRejected(Plan::factory()->published()->create(), self::NOT_DRAFT_MESSAGE);
        $this->assertRejected(Plan::factory()->archived()->create(), self::NOT_DRAFT_MESSAGE);
    }

    public function test_status_is_checked_before_students(): void
    {
        $plan = Plan::factory()->published()->create();
        User::factory()->student()->inProgress()->withPlan($plan)->create();

        // 公開中で受講者もいるときは、先に確認する「状態」のメッセージが出る
        $this->assertRejected($plan, self::NOT_DRAFT_MESSAGE);
    }

    // ---------- ② つながりで削除できない ----------

    public function test_draft_plan_with_in_progress_student_cannot_be_deleted(): void
    {
        $plan = Plan::factory()->draft()->create();
        User::factory()->student()->inProgress()->withPlan($plan)->create();

        $this->assertRejected($plan, self::IN_USE_MESSAGE);
    }

    public function test_draft_plan_with_only_graduated_student_cannot_be_deleted(): void
    {
        $plan = Plan::factory()->draft()->create();
        User::factory()->student()->graduated()->withPlan($plan)->create();

        $this->assertRejected($plan, self::IN_USE_MESSAGE);
    }

    public function test_draft_plan_with_only_withdrawn_soft_deleted_student_cannot_be_deleted(): void
    {
        $plan = Plan::factory()->draft()->create();
        $withdrawn = User::factory()->student()->withdrawn()->withPlan($plan)->create();
        // 退会した人は SoftDelete（deleted_at が入るだけで、DB の行は残る）
        $withdrawn->delete();

        $this->assertRejected($plan, self::IN_USE_MESSAGE);
    }

    public function test_draft_plan_with_only_plan_log_cannot_be_deleted(): void
    {
        $plan = Plan::factory()->draft()->create();
        // 受講者はいないが、受講履歴だけが残っている（招待を送り直してプランを変えたときなど）
        UserPlanLog::factory()->create(['plan_id' => $plan->id]);

        $this->assertRejected($plan, self::IN_USE_MESSAGE);
    }

    // ---------- 管理者以外 ----------

    public function test_student_and_coach_cannot_delete_plan(): void
    {
        $plan = Plan::factory()->draft()->create();

        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->delete(route('admin.plans.destroy', $plan))->assertForbidden();
        }

        $this->assertModelExists($plan);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $plan = Plan::factory()->draft()->create();

        $this->delete(route('admin.plans.destroy', $plan))->assertRedirect(route('login'));
        $this->assertModelExists($plan);
    }

    /**
     * 削除できないプランに削除を送ると、元の画面（詳細）に戻されて error のメッセージが出て、プランが残っていることを確かめる。
     */
    private function assertRejected(Plan $plan, string $message): void
    {
        $admin = User::factory()->admin()->create();
        $showUrl = route('admin.plans.show', $plan);

        // 詳細画面から押した想定（Handler は「元の画面」に戻すため、from で元の画面を指定する）
        $response = $this->actingAs($admin)->from($showUrl)->delete(route('admin.plans.destroy', $plan));

        $response->assertRedirect($showUrl);
        $response->assertSessionHas('error', $message);
        $this->assertModelExists($plan);
    }
}
