<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 質問掲示板の一覧・詳細で N+1 が起きないことを検証する Feature テスト。
 * スレッドや回答の件数を増やしても、発行されるクエリ数がほぼ増えないことを確認する。
 */
class IndexQueryCountTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_query_count_does_not_grow_with_thread_count(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $this->createThreadsWithReply(2);

        $baseline = $this->countQueriesFor(fn () => $this->actingAs($student)->get(route('qa-board.index')));
        $this->createThreadsWithReply(10);
        $scaled = $this->countQueriesFor(fn () => $this->actingAs($student)->get(route('qa-board.index')));

        $this->assertLessThanOrEqual(
            $baseline + 3,
            $scaled,
            "質問掲示板の一覧で N+1 が起きている(基準 {$baseline} → 増加後 {$scaled})。投稿者・資格を with、回答数を withCount で取得しているか確認",
        );
    }

    public function test_show_query_count_does_not_grow_with_reply_count(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();
        QaReply::factory()->count(2)->for($thread, 'thread')->create();

        $baseline = $this->countQueriesFor(fn () => $this->actingAs($student)->get(route('qa-board.show', $thread)));
        QaReply::factory()->count(10)->for($thread, 'thread')->create();
        $scaled = $this->countQueriesFor(fn () => $this->actingAs($student)->get(route('qa-board.show', $thread)));

        $this->assertLessThanOrEqual(
            $baseline + 3,
            $scaled,
            "質問掲示板の詳細で N+1 が起きている(基準 {$baseline} → 増加後 {$scaled})。回答者を with でまとめて取得しているか確認",
        );
    }

    private function createThreadsWithReply(int $count): void
    {
        QaThread::factory()->count($count)->create()->each(
            fn (QaThread $thread) => QaReply::factory()->for($thread, 'thread')->create(),
        );
    }

    private function countQueriesFor(\Closure $closure): int
    {
        $count = 0;
        DB::listen(function () use (&$count): void {
            $count++;
        });

        $closure();

        return $count;
    }
}
