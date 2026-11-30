<?php

declare(strict_types=1);

namespace Tests\Feature\Http\AdminQaBoard;

use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 質問掲示板モデレーションの一覧(GET /admin/qa-board)を検証する Feature テスト。
 * 管理者は公開停止中の資格も含めて全スレッドを見られること、管理者以外は入れないことを確認する。
 */
class IndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_threads_of_all_certifications(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        QaThread::factory()->for(Certification::factory()->published())->create();
        QaThread::factory()->for(Certification::factory()->draft())->create();
        QaThread::factory()->for(Certification::factory()->archived())->create();

        $response = $this->actingAs($admin)->get(route('admin.qa-board.index'));

        $response->assertOk();
        $response->assertSee('質問掲示板モデレーション');
        $this->assertSame(3, $response->viewData('threads')->total());
    }

    public function test_certification_options_for_admin_are_all_certifications(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        Certification::factory()->published()->create();
        Certification::factory()->draft()->create();
        Certification::factory()->archived()->create();

        $response = $this->actingAs($admin)->get(route('admin.qa-board.index'));

        $this->assertCount(3, $response->viewData('certifications'));
    }

    public function test_student_and_coach_cannot_access_admin_index(): void
    {
        $this->actingAs(User::factory()->student()->inProgress()->create())
            ->get(route('admin.qa-board.index'))
            ->assertForbidden();
        $this->actingAs(User::factory()->coach()->inProgress()->create())
            ->get(route('admin.qa-board.index'))
            ->assertForbidden();
    }
}
