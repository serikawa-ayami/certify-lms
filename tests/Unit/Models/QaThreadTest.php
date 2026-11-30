<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Enums\QaThreadStatus;
use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * QaThread モデルのリレーション・Cast・削除時の動きを検証する Unit テスト。
 */
class QaThreadTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_relation_returns_author(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();

        $this->assertTrue($thread->user->is($author));
    }

    public function test_certification_relation_returns_target_certification(): void
    {
        $certification = Certification::factory()->published()->create();
        $thread = QaThread::factory()->for($certification)->create();

        $this->assertTrue($thread->certification->is($certification));
    }

    public function test_replies_relation_returns_attached_replies(): void
    {
        $thread = QaThread::factory()->create();
        QaReply::factory()->count(2)->for($thread, 'thread')->create();

        $this->assertCount(2, $thread->replies);
    }

    public function test_status_defaults_to_open_in_database(): void
    {
        // status を指定せずに保存すると、DB の初期値 unresolved(Open)になる
        $thread = QaThread::create([
            'user_id' => User::factory()->student()->inProgress()->create()->id,
            'certification_id' => Certification::factory()->published()->create()->id,
            'title' => 'タイトル',
            'body' => '本文',
        ]);

        $this->assertSame(QaThreadStatus::Open, $thread->fresh()->status);
        $this->assertNull($thread->fresh()->resolved_at);
    }

    public function test_resolved_state_casts_status_and_resolved_at(): void
    {
        $thread = QaThread::factory()->resolved()->create();

        $this->assertSame(QaThreadStatus::Resolved, $thread->fresh()->status);
        $this->assertInstanceOf(CarbonInterface::class, $thread->fresh()->resolved_at);
    }

    public function test_deleting_thread_also_deletes_its_replies(): void
    {
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->for($thread, 'thread')->create();

        $thread->delete();

        $this->assertDatabaseMissing('qa_threads', ['id' => $thread->id]);
        $this->assertDatabaseMissing('qa_replies', ['id' => $reply->id]);
    }
}
