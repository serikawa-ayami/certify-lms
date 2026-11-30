<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 質問掲示板の「解決済にする」(POST /qa-board/{thread}/resolve)と
 * 「未解決に戻す」(POST /qa-board/{thread}/unresolve)を検証する Feature テスト。
 * 状態と解決日時の切り替え・移動先とメッセージ・切り替えられないユーザー・一覧の絞り込みとの連動を確認する。
 */
class ResolveTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 解決済にする ----------

    public function test_author_can_resolve_thread(): void
    {
        $this->travelTo(now()->startOfSecond());
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->unresolved()->for($author)->create();

        $response = $this->actingAs($author)->post(route('qa-board.resolve', $thread));

        $response->assertRedirect(route('qa-board.show', $thread));
        $response->assertSessionHas('success', '解決済にしました。');
        $thread->refresh();
        $this->assertSame(QaThreadStatus::Resolved, $thread->status);
        // 解決した日時に、解決済にした時刻が入る
        $this->assertTrue($thread->resolved_at->equalTo(now()));
    }

    public function test_resolving_already_resolved_thread_keeps_first_resolved_at(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $firstResolvedAt = now()->subDay()->startOfSecond();
        $thread = QaThread::factory()->for($author)->create([
            'status' => QaThreadStatus::Resolved,
            'resolved_at' => $firstResolvedAt,
        ]);

        // ブラウザの「戻る」やボタンの 2 回押しで、解決済のスレッドにもう一度届いた場合
        $this->actingAs($author)->post(route('qa-board.resolve', $thread))
            ->assertRedirect(route('qa-board.show', $thread));

        // 最初に解決した日時は、今の時刻で上書きされない
        $thread->refresh();
        $this->assertSame(QaThreadStatus::Resolved, $thread->status);
        $this->assertTrue($thread->resolved_at->equalTo($firstResolvedAt));
    }

    // ---------- 未解決に戻す ----------

    public function test_author_can_unresolve_thread(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->resolved()->for($author)->create();

        $response = $this->actingAs($author)->post(route('qa-board.unresolve', $thread));

        $response->assertRedirect(route('qa-board.show', $thread));
        $response->assertSessionHas('success', '未解決に戻しました。');
        $thread->refresh();
        $this->assertSame(QaThreadStatus::Open, $thread->status);
        // 未解決に戻すと、解決した日時は空になる
        $this->assertNull($thread->resolved_at);
    }

    // ---------- 切り替えられないユーザー ----------

    public function test_other_student_cannot_resolve_or_unresolve(): void
    {
        $other = User::factory()->student()->inProgress()->create();
        $unresolved = QaThread::factory()->unresolved()->create();
        $resolved = QaThread::factory()->resolved()->create();

        $this->actingAs($other)->post(route('qa-board.resolve', $unresolved))->assertForbidden();
        $this->actingAs($other)->post(route('qa-board.unresolve', $resolved))->assertForbidden();

        $this->assertSame(QaThreadStatus::Open, $unresolved->refresh()->status);
        $this->assertSame(QaThreadStatus::Resolved, $resolved->refresh()->status);
    }

    public function test_coach_cannot_resolve_thread(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $thread = QaThread::factory()->unresolved()->create();

        $this->actingAs($coach)->post(route('qa-board.resolve', $thread))->assertForbidden();

        $this->assertSame(QaThreadStatus::Open, $thread->refresh()->status);
    }

    public function test_graduated_author_cannot_resolve_thread(): void
    {
        $author = User::factory()->student()->graduated()->create();
        $thread = QaThread::factory()->unresolved()->for($author)->create();

        // 投稿者本人でも、受講中でなければ切り替えられない
        $this->actingAs($author)->post(route('qa-board.resolve', $thread))->assertForbidden();

        $this->assertSame(QaThreadStatus::Open, $thread->refresh()->status);
    }

    // ---------- 一覧の絞り込みとの連動 ----------

    public function test_resolved_thread_moves_from_unresolved_filter_to_resolved_filter(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->unresolved()->for($author)->create(['title' => '解決済にする質問']);

        $this->actingAs($author)->post(route('qa-board.resolve', $thread));

        // 「解決済」で絞り込むと表示される
        $this->actingAs($author)->get(route('qa-board.index', ['status' => 'resolved']))
            ->assertOk()
            ->assertSee('解決済にする質問');
        // 「未解決」で絞り込むと表示されない
        $this->actingAs($author)->get(route('qa-board.index', ['status' => 'unresolved']))
            ->assertOk()
            ->assertDontSee('解決済にする質問');
    }
}
