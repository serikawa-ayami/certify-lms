<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * QaReply モデルのリレーションを検証する Unit テスト。
 */
class QaReplyTest extends TestCase
{
    use RefreshDatabase;

    public function test_thread_relation_returns_parent_thread(): void
    {
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->for($thread, 'thread')->create();

        $this->assertTrue($reply->thread->is($thread));
    }

    public function test_user_relation_returns_author(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $reply = QaReply::factory()->for($coach)->create();

        $this->assertTrue($reply->user->is($coach));
    }
}
