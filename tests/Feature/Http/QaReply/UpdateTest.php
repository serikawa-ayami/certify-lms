<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 質問掲示板の回答の編集(GET /qa-board/{thread}/replies/{reply}/edit・PATCH /qa-board/{thread}/replies/{reply})を検証する Feature テスト。
 * 編集画面・更新される内容・移動先とメッセージ・入力エラー・編集できないユーザー・URL のスレッドと回答の組み合わせを確認する。
 */
class UpdateTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 編集画面 ----------

    public function test_author_can_open_edit_screen(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create(['title' => 'スレッドのタイトル']);
        $reply = QaReply::factory()->for($thread, 'thread')->for($author)->create(['body' => '編集前の回答']);

        $response = $this->actingAs($author)->get(route('qa-board.replies.edit', ['thread' => $thread, 'reply' => $reply]));

        $response->assertOk();
        $response->assertSee('スレッドのタイトル');
        $response->assertSee('編集前の回答');
    }

    public function test_other_user_cannot_open_edit_screen(): void
    {
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->for($thread, 'thread')->create();
        $other = User::factory()->student()->inProgress()->create();

        $this->actingAs($other)->get(route('qa-board.replies.edit', ['thread' => $thread, 'reply' => $reply]))
            ->assertForbidden();
    }

    // ---------- 更新 ----------

    public function test_author_can_update_reply(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->for($thread, 'thread')->for($author)->create();

        $response = $this->actingAs($author)->patch(
            route('qa-board.replies.update', ['thread' => $thread, 'reply' => $reply]),
            ['body' => '更新後の回答'],
        );

        $response->assertRedirect(route('qa-board.show', $thread));
        $response->assertSessionHas('success', '回答を更新しました。');
        $this->assertSame('更新後の回答', $reply->refresh()->body);
    }

    // ---------- 入力エラー ----------

    public function test_invalid_body_shows_error_message_and_does_not_update(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->for($thread, 'thread')->for($author)->create(['body' => '編集前の回答']);

        $response = $this->actingAs($author)->patch(
            route('qa-board.replies.update', ['thread' => $thread, 'reply' => $reply]),
            ['body' => str_repeat('あ', 5001)],
        );

        $response->assertSessionHasErrors(['body' => '回答 は 5000 文字以内で入力してください。']);
        $this->assertSame('編集前の回答', $reply->refresh()->body);
    }

    // ---------- 編集できないユーザー ----------

    public function test_other_user_cannot_update_reply(): void
    {
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->for($thread, 'thread')->create(['body' => '編集前の回答']);
        $other = User::factory()->student()->inProgress()->create();

        $this->actingAs($other)->patch(
            route('qa-board.replies.update', ['thread' => $thread, 'reply' => $reply]),
            ['body' => '書き換え'],
        )->assertForbidden();

        $this->assertSame('編集前の回答', $reply->refresh()->body);
    }

    // ---------- URL のスレッドと回答の組み合わせ ----------

    public function test_reply_of_another_thread_returns_404(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $threadA = QaThread::factory()->create();
        $threadB = QaThread::factory()->create();
        $replyOfB = QaReply::factory()->for($threadB, 'thread')->for($author)->create(['body' => '編集前の回答']);

        // スレッド A の ID と、スレッド B の回答の ID を組み合わせた URL は存在しないものとして扱う
        $this->actingAs($author)
            ->get(route('qa-board.replies.edit', ['thread' => $threadA, 'reply' => $replyOfB]))
            ->assertNotFound();
        $this->actingAs($author)
            ->patch(route('qa-board.replies.update', ['thread' => $threadA, 'reply' => $replyOfB]), ['body' => '書き換え'])
            ->assertNotFound();

        $this->assertSame('編集前の回答', $replyOfB->refresh()->body);
    }
}
