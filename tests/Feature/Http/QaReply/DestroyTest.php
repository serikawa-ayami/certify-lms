<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 質問掲示板の回答の削除(DELETE /qa-board/{thread}/replies/{reply})を検証する Feature テスト。
 * 回答した本人は削除できること、ほかのユーザーは削除できないこと、URL のスレッドと回答の組み合わせを確認する。
 */
class DestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_author_can_delete_reply(): void
    {
        $author = User::factory()->coach()->inProgress()->create();
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->for($thread, 'thread')->for($author)->create();

        $response = $this->actingAs($author)->delete(route('qa-board.replies.destroy', ['thread' => $thread, 'reply' => $reply]));

        // スレッドは残っているため、スレッドの詳細へ戻る
        $response->assertRedirect(route('qa-board.show', $thread));
        $response->assertSessionHas('success', '回答を削除しました。');
        $this->assertModelMissing($reply);
        $this->assertModelExists($thread);
    }

    public function test_other_user_cannot_delete_reply(): void
    {
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->for($thread, 'thread')->create();
        $other = User::factory()->student()->inProgress()->create();

        $this->actingAs($other)->delete(route('qa-board.replies.destroy', ['thread' => $thread, 'reply' => $reply]))
            ->assertForbidden();

        $this->assertModelExists($reply);
    }

    public function test_reply_of_another_thread_returns_404(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $threadA = QaThread::factory()->create();
        $threadB = QaThread::factory()->create();
        $replyOfB = QaReply::factory()->for($threadB, 'thread')->for($author)->create();

        $this->actingAs($author)->delete(route('qa-board.replies.destroy', ['thread' => $threadA, 'reply' => $replyOfB]))
            ->assertNotFound();

        $this->assertModelExists($replyOfB);
    }
}
