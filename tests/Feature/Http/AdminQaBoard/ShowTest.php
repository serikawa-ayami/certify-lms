<?php

declare(strict_types=1);

namespace Tests\Feature\Http\AdminQaBoard;

use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 質問掲示板モデレーションのスレッド詳細(GET /admin/qa-board/{thread})を検証する Feature テスト。
 * 管理者は公開停止中の資格のスレッドも見られること、回答フォームの代わりに案内が出ることを確認する。
 */
class ShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_thread_of_archived_certification(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $thread = QaThread::factory()->for(Certification::factory()->archived())->create(['title' => 'アーカイブの資格の質問']);
        QaReply::factory()->for($thread, 'thread')->create(['body' => '回答の本文']);

        $response = $this->actingAs($admin)->get(route('admin.qa-board.show', $thread));

        $response->assertOk();
        $response->assertSee('アーカイブの資格の質問');
        $response->assertSee('回答の本文');
        // 管理者は回答できないため、回答フォームの代わりに案内メッセージが出る
        $response->assertSee('管理者は閲覧 + モデレーション削除のみ可能で、回答投稿はできません。');
    }

    public function test_student_cannot_access_admin_show(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();

        $this->actingAs($student)->get(route('admin.qa-board.show', $thread))->assertForbidden();
    }
}
