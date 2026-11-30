<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 質問掲示板のスレッド詳細(GET /qa-board/{thread})を検証する Feature テスト。
 * 表示内容・回答の並び順・見られないスレッドの 403・アクセスできないユーザーを確認する。
 */
class ShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_view_thread_with_replies(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create(['title' => '質問のタイトル', 'body' => '質問の本文']);
        QaReply::factory()->for($thread, 'thread')->create(['body' => '回答の本文']);

        $response = $this->actingAs($student)->get(route('qa-board.show', $thread));

        $response->assertOk();
        $response->assertSee('質問のタイトル');
        $response->assertSee('質問の本文');
        $response->assertSee('回答の本文');
    }

    public function test_replies_are_ordered_oldest_first(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();
        $new = QaReply::factory()->for($thread, 'thread')->create(['created_at' => now()]);
        $old = QaReply::factory()->for($thread, 'thread')->create(['created_at' => now()->subDay()]);

        $response = $this->actingAs($student)->get(route('qa-board.show', $thread));

        $this->assertSame([$old->id, $new->id], $response->viewData('thread')->replies->pluck('id')->all());
    }

    public function test_assigned_coach_can_view_thread(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $this->assignCoach($certification, $coach);
        $thread = QaThread::factory()->for($certification)->create();

        $this->actingAs($coach)->get(route('qa-board.show', $thread))->assertOk();
    }

    public function test_coach_cannot_view_thread_of_not_assigned_certification(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $thread = QaThread::factory()->for(Certification::factory()->published())->create();

        $this->actingAs($coach)->get(route('qa-board.show', $thread))->assertForbidden();
    }

    public function test_student_cannot_view_thread_of_archived_certification(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for(Certification::factory()->archived())->create();

        $this->actingAs($student)->get(route('qa-board.show', $thread))->assertForbidden();
    }

    public function test_graduated_student_cannot_view_thread(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $thread = QaThread::factory()->create();

        $this->actingAs($student)->get(route('qa-board.show', $thread))->assertForbidden();
    }

    public function test_unknown_thread_returns_404(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)->get(route('qa-board.show', (string) Str::ulid()))->assertNotFound();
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
