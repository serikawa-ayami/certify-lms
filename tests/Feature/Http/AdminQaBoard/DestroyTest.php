<?php

declare(strict_types=1);

namespace Tests\Feature\Http\AdminQaBoard;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 質問掲示板モデレーションのスレッド削除(DELETE /admin/qa-board/{thread})を検証する Feature テスト。
 * 管理者は回答があっても削除でき、回答も一緒に消えること、管理者以外は使えないことを確認する。
 */
class DestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_delete_thread_with_replies(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->for($thread, 'thread')->create();

        $response = $this->actingAs($admin)->delete(route('admin.qa-board.destroy', $thread));

        // 管理者画面から削除したときは、管理者の一覧へ戻る
        $response->assertRedirect(route('admin.qa-board.index'));
        $response->assertSessionHas('success', '質問を削除しました。');
        $this->assertModelMissing($thread);
        // スレッドの回答も一緒に削除される(外部キーの cascadeOnDelete)
        $this->assertModelMissing($reply);
    }

    public function test_student_cannot_use_admin_destroy(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();

        // 投稿者本人でも、管理者画面のルートは使えない
        $this->actingAs($author)->delete(route('admin.qa-board.destroy', $thread))->assertForbidden();

        $this->assertModelExists($thread);
    }
}
