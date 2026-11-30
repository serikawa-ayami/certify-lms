<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 質問掲示板のスレッド削除(DELETE /qa-board/{thread})を検証する Feature テスト。
 * 投稿者本人は回答が 0 件のときだけ削除できること、ほかのユーザーは削除できないことを確認する。
 */
class DestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_author_can_delete_thread_without_replies(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();

        $response = $this->actingAs($author)->delete(route('qa-board.destroy', $thread));

        $response->assertRedirect(route('qa-board.index'));
        $response->assertSessionHas('success', '質問を削除しました。');
        $this->assertModelMissing($thread);
    }

    public function test_author_cannot_delete_thread_with_replies(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();
        QaReply::factory()->for($thread, 'thread')->create();

        // 回答が付いたあとに削除すると、回答してくれた人の回答も消えてしまうため削除できない
        $this->actingAs($author)->delete(route('qa-board.destroy', $thread))->assertForbidden();

        $this->assertModelExists($thread);
    }

    public function test_other_student_cannot_delete_thread(): void
    {
        $thread = QaThread::factory()->create();
        $other = User::factory()->student()->inProgress()->create();

        $this->actingAs($other)->delete(route('qa-board.destroy', $thread))->assertForbidden();

        $this->assertModelExists($thread);
    }

    public function test_coach_cannot_delete_thread(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $thread = QaThread::factory()->create();

        $this->actingAs($coach)->delete(route('qa-board.destroy', $thread))->assertForbidden();

        $this->assertModelExists($thread);
    }
}
