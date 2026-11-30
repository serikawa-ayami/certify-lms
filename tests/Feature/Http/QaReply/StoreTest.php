<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaReply;

use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 質問掲示板の回答の投稿(POST /qa-board/{thread}/replies)を検証する Feature テスト。
 * 保存される内容・移動先とメッセージ・解決済のスレッドへの回答・入力エラー・回答できないユーザーを確認する。
 */
class StoreTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 保存 ----------

    public function test_student_can_reply_to_thread(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();

        $response = $this->actingAs($student)->post(route('qa-board.replies.store', $thread), [
            'body' => '回答の本文',
        ]);

        $response->assertRedirect(route('qa-board.show', $thread));
        $response->assertSessionHas('success', '回答を投稿しました。');
        $reply = QaReply::query()->sole();
        $this->assertSame($thread->id, $reply->qa_thread_id);
        $this->assertSame($student->id, $reply->user_id);
        $this->assertSame('回答の本文', $reply->body);
    }

    public function test_assigned_coach_can_reply_to_thread(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $this->assignCoach($certification, $coach);
        $thread = QaThread::factory()->for($certification)->create();

        $this->actingAs($coach)->post(route('qa-board.replies.store', $thread), ['body' => 'コーチの回答'])
            ->assertRedirect(route('qa-board.show', $thread));

        $this->assertSame($coach->id, QaReply::query()->sole()->user_id);
    }

    public function test_student_can_reply_to_resolved_thread(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->resolved()->create();

        // 解決後も補足や別の解き方を書けるよう、解決済のスレッドにも回答できる
        $this->actingAs($student)->post(route('qa-board.replies.store', $thread), ['body' => '補足の回答'])
            ->assertRedirect(route('qa-board.show', $thread));

        $this->assertSame(1, QaReply::query()->count());
    }

    public function test_replier_and_thread_come_from_login_user_and_url_even_if_sent(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();
        $anotherThread = QaThread::factory()->create();

        // フォームに他人の user_id や別スレッドの qa_thread_id を付けて送っても使われない
        $this->actingAs($student)->post(route('qa-board.replies.store', $thread), [
            'body' => '回答の本文',
            'user_id' => $other->id,
            'qa_thread_id' => $anotherThread->id,
        ]);

        $reply = QaReply::query()->sole();
        $this->assertSame($student->id, $reply->user_id);
        $this->assertSame($thread->id, $reply->qa_thread_id);
    }

    // ---------- 入力エラー ----------

    public function test_empty_body_shows_error_message(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();

        $response = $this->actingAs($student)->post(route('qa-board.replies.store', $thread), ['body' => '']);

        $response->assertSessionHasErrors(['body' => '回答 を入力してください。']);
        $this->assertSame(0, QaReply::query()->count());
    }

    public function test_too_long_body_shows_error_message(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();

        $response = $this->actingAs($student)->post(route('qa-board.replies.store', $thread), [
            'body' => str_repeat('あ', 5001),
        ]);

        $response->assertSessionHasErrors(['body' => '回答 は 5000 文字以内で入力してください。']);
        $this->assertSame(0, QaReply::query()->count());
    }

    // ---------- 回答できないユーザー ----------

    public function test_coach_cannot_reply_to_thread_of_not_assigned_certification(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $thread = QaThread::factory()->for(Certification::factory()->published())->create();

        $this->actingAs($coach)->post(route('qa-board.replies.store', $thread), ['body' => '回答'])
            ->assertForbidden();

        $this->assertSame(0, QaReply::query()->count());
    }

    public function test_student_cannot_reply_to_thread_of_archived_certification(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for(Certification::factory()->archived())->create();

        $this->actingAs($student)->post(route('qa-board.replies.store', $thread), ['body' => '回答'])
            ->assertForbidden();

        $this->assertSame(0, QaReply::query()->count());
    }

    public function test_graduated_student_cannot_reply(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $thread = QaThread::factory()->create();

        $this->actingAs($student)->post(route('qa-board.replies.store', $thread), ['body' => '回答'])
            ->assertForbidden();

        $this->assertSame(0, QaReply::query()->count());
    }

    private function assignCoach(Certification $certification, User $coach): void
    {
        $certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => User::factory()->admin()->create()->id,
            'assigned_at' => now(),
            'unassigned_at' => null,
        ]);
    }
}
