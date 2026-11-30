<?php

declare(strict_types=1);

namespace Tests\Feature\Http\AdminQaBoard;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 質問掲示板モデレーションの回答削除(DELETE /admin/qa-board/{thread}/replies/{reply})を検証する Feature テスト。
 * 管理者は任意の回答を削除でき、管理者のスレッド詳細へ戻ること、管理者以外は使えないことを確認する。
 */
class ReplyDestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_delete_any_reply(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->for($thread, 'thread')->create();

        $response = $this->actingAs($admin)->delete(route('admin.qa-board.replies.destroy', ['thread' => $thread, 'reply' => $reply]));

        // 管理者画面から削除したときは、管理者のスレッド詳細へ戻る
        $response->assertRedirect(route('admin.qa-board.show', $thread));
        $response->assertSessionHas('success', '回答を削除しました。');
        $this->assertModelMissing($reply);
    }

    public function test_student_cannot_use_admin_reply_destroy(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->for($thread, 'thread')->for($author)->create();

        // 回答した本人でも、管理者画面のルートは使えない
        $this->actingAs($author)->delete(route('admin.qa-board.replies.destroy', ['thread' => $thread, 'reply' => $reply]))
            ->assertForbidden();

        $this->assertModelExists($reply);
    }
}
