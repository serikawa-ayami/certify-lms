<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Enums\PlanStatus;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * プランの編集（GET /admin/plans/{plan}/edit・PUT /admin/plans/{plan}）を検証する Feature テスト。
 * 下書き・アーカイブはそのまま更新し、公開中は新しいプランを作り変更前をアーカイブにすること
 * （受講者は変更前のプランに残る・変更がなければ作らない）、入力エラー・管理者以外の 403 を確認する。
 */
class UpdateTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 編集画面 ----------

    public function test_admin_can_open_edit_page_with_current_values(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->create(['name' => '今のプラン名']);

        $response = $this->actingAs($admin)->get(route('admin.plans.edit', $plan));

        $response->assertOk();
        $response->assertSee('今のプラン名');
    }

    public function test_student_and_coach_cannot_open_edit_page(): void
    {
        $plan = Plan::factory()->create();

        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.plans.edit', $plan))->assertForbidden();
        }
    }

    // ---------- 下書き・アーカイブのプラン（そのまま更新） ----------

    public function test_admin_can_update_draft_plan_in_place_and_is_redirected_to_show(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();

        $response = $this->actingAs($admin)->put(route('admin.plans.update', $plan), $this->validInput());

        $response->assertRedirect(route('admin.plans.show', $plan));
        $response->assertSessionHas('success', 'プランを更新しました。');
        $this->assertSame(1, Plan::count());
        $plan->refresh();
        $this->assertSame('新しいプラン名', $plan->name);
        $this->assertSame('新しい説明', $plan->description);
        $this->assertSame(180, $plan->duration_days);
        $this->assertSame(24, $plan->default_meeting_quota);
        $this->assertSame(25, $plan->sort_order);
        $this->assertSame(PlanStatus::Draft, $plan->status);
    }

    public function test_archived_plan_is_updated_in_place(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->archived()->create();

        $response = $this->actingAs($admin)->put(route('admin.plans.update', $plan), $this->validInput(['duration_days' => 60]));

        $response->assertRedirect(route('admin.plans.show', $plan));
        $this->assertSame(1, Plan::count());
        $this->assertSame(60, $plan->refresh()->duration_days);
        $this->assertSame(PlanStatus::Archived, $plan->status);
    }

    public function test_status_in_input_is_ignored(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();

        // 開発者ツールなどで status=published を足して送っても、状態は変わらない
        $this->actingAs($admin)->put(route('admin.plans.update', $plan), $this->validInput(['status' => 'published']));

        $this->assertSame(PlanStatus::Draft, $plan->refresh()->status);
    }

    public function test_only_updater_changes_and_creator_stays_the_same(): void
    {
        $creator = User::factory()->admin()->create();
        $editor = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create([
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ]);

        $this->actingAs($editor)->put(route('admin.plans.update', $plan), $this->validInput());

        $plan->refresh();
        $this->assertSame($creator->id, $plan->created_by_user_id);
        $this->assertSame($editor->id, $plan->updated_by_user_id);
    }

    public function test_empty_sort_order_keeps_current_value_and_empty_description_becomes_null(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create(['sort_order' => 40, 'description' => '今の説明']);

        $this->actingAs($admin)->put(route('admin.plans.update', $plan), $this->validInput([
            'sort_order' => '',
            'description' => '',
        ]));

        $plan->refresh();
        $this->assertSame(40, $plan->sort_order);
        $this->assertNull($plan->description);
    }

    // ---------- 公開中のプラン（新しいプランを作り、変更前をアーカイブ） ----------

    public function test_editing_published_plan_creates_new_published_plan_and_archives_old_one(): void
    {
        $creator = User::factory()->admin()->create();
        $editor = User::factory()->admin()->create();
        $old = Plan::factory()->published()->create([
            'name' => '3 ヶ月プラン',
            'duration_days' => 90,
            'default_meeting_quota' => 12,
            'sort_order' => 20,
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ]);

        $response = $this->actingAs($editor)->put(route('admin.plans.update', $old), $this->validInput());

        $new = Plan::whereKeyNot($old->id)->sole();

        // 新しいプランの詳細へ移動し、変更前をアーカイブしたことも伝える
        $response->assertRedirect(route('admin.plans.show', $new));
        $response->assertSessionHas('success', 'プランを更新しました。変更前のプランはアーカイブしました。');

        // 新しいプラン：入力した内容で「公開中」。作成者・最終更新者は編集した管理者
        $this->assertSame(PlanStatus::Published, $new->status);
        $this->assertSame('新しいプラン名', $new->name);
        $this->assertSame('新しい説明', $new->description);
        $this->assertSame(180, $new->duration_days);
        $this->assertSame(24, $new->default_meeting_quota);
        $this->assertSame(25, $new->sort_order);
        $this->assertSame($editor->id, $new->created_by_user_id);
        $this->assertSame($editor->id, $new->updated_by_user_id);

        // 変更前のプラン：内容は変えずに「アーカイブ」。最終更新者だけ編集した管理者に変わる
        $old->refresh();
        $this->assertSame(PlanStatus::Archived, $old->status);
        $this->assertSame('3 ヶ月プラン', $old->name);
        $this->assertSame(90, $old->duration_days);
        $this->assertSame(12, $old->default_meeting_quota);
        $this->assertSame(20, $old->sort_order);
        $this->assertSame($creator->id, $old->created_by_user_id);
        $this->assertSame($editor->id, $old->updated_by_user_id);
    }

    public function test_students_stay_on_old_plan_when_published_plan_is_edited(): void
    {
        $admin = User::factory()->admin()->create();
        $old = Plan::factory()->published()->create(['duration_days' => 90]);
        $invited = User::factory()->student()->invited()->withPlan($old)->create();
        $inProgress = User::factory()->student()->inProgress()->withPlan($old)->create();

        $this->actingAs($admin)->put(route('admin.plans.update', $old), $this->validInput(['duration_days' => 60]));

        // 受講者は変更前のプランに残る（招待中の人は、招待したときの受講期間 90 日のまま受講を始められる）
        $this->assertSame($old->id, $invited->refresh()->plan_id);
        $this->assertSame($old->id, $inProgress->refresh()->plan_id);
        $this->assertSame(90, $invited->plan->duration_days);
    }

    public function test_new_plan_inherits_sort_order_when_left_empty(): void
    {
        $admin = User::factory()->admin()->create();
        $old = Plan::factory()->published()->create(['sort_order' => 30]);

        $this->actingAs($admin)->put(route('admin.plans.update', $old), $this->validInput(['sort_order' => '']));

        // 招待・延長の選択肢で並ぶ位置が変わらないように、変更前のプランの並び順を引き継ぐ
        $this->assertSame(30, Plan::whereKeyNot($old->id)->sole()->sort_order);
    }

    public function test_saving_published_plan_without_changes_does_not_create_new_plan(): void
    {
        $creator = User::factory()->admin()->create();
        $editor = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->create([
            'name' => '3 ヶ月プラン',
            'description' => '説明',
            'duration_days' => 90,
            'default_meeting_quota' => 12,
            'sort_order' => 20,
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ]);

        // 編集画面の値をそのまま送る（数字はフォームから文字として届く。並び順は空欄）
        $response = $this->actingAs($editor)->put(route('admin.plans.update', $plan), [
            'name' => '3 ヶ月プラン',
            'description' => '説明',
            'duration_days' => '90',
            'default_meeting_quota' => '12',
            'sort_order' => '',
        ]);

        $response->assertRedirect(route('admin.plans.show', $plan));
        $response->assertSessionHas('info', '変更がなかったため、プランは更新していません。');
        $this->assertSame(1, Plan::count());
        $plan->refresh();
        $this->assertSame(PlanStatus::Published, $plan->status);
        $this->assertSame($creator->id, $plan->updated_by_user_id);
    }

    // ---------- 入力エラー ----------

    public function test_invalid_input_shows_japanese_errors_and_plan_is_not_changed(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create(['name' => '今のプラン名']);

        $response = $this->actingAs($admin)->put(route('admin.plans.update', $plan), $this->validInput([
            'name' => '',
            'duration_days' => 0,
            'default_meeting_quota' => 1001,
        ]));

        $response->assertSessionHasErrors([
            'name' => 'プラン名 を入力してください。',
            'duration_days' => '受講期間 は 1 以上の値を指定してください。',
            'default_meeting_quota' => '初期付与面談回数 は 1000 以下の値を指定してください。',
        ]);
        $this->assertSame('今のプラン名', $plan->refresh()->name);
    }

    // ---------- 管理者以外 ----------

    public function test_student_and_coach_cannot_update_plan(): void
    {
        $plan = Plan::factory()->draft()->create(['name' => '今のプラン名']);

        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->put(route('admin.plans.update', $plan), $this->validInput())->assertForbidden();
        }

        $this->assertSame('今のプラン名', $plan->refresh()->name);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $plan = Plan::factory()->create();

        $this->put(route('admin.plans.update', $plan), $this->validInput())->assertRedirect(route('login'));
    }

    /**
     * 正しい入力。$overrides で一部の項目だけ書き換える。
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function validInput(array $overrides = []): array
    {
        return array_merge([
            'name' => '新しいプラン名',
            'description' => '新しい説明',
            'duration_days' => 180,
            'default_meeting_quota' => 24,
            'sort_order' => 25,
        ], $overrides);
    }
}
