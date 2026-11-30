<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use App\Policies\QaThreadPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * QaThreadPolicy の認可ルール(S-B-01 シート「認可ルールの設計」No.1〜5・10)を検証する Unit テスト。
 */
class QaThreadPolicyTest extends TestCase
{
    use RefreshDatabase;

    private QaThreadPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new QaThreadPolicy;
    }

    // view(No.1一覧・詳細を見る（受講生＝公開中 / コーチ＝担当かつ公開中 / 管理者＝全部）・No.10見られないスレッド（担当外・公開停止中）は view が false)

    public function test_student_can_view_thread_of_published_certification(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for(Certification::factory()->published())->create();

        $this->assertTrue($this->policy->view($student, $thread));
    }

    public function test_student_cannot_view_thread_of_unpublished_certification(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $draft = QaThread::factory()->for(Certification::factory()->draft())->create();
        $archived = QaThread::factory()->for(Certification::factory()->archived())->create();

        $this->assertFalse($this->policy->view($student, $draft));
        $this->assertFalse($this->policy->view($student, $archived));
    }

    public function test_coach_can_view_only_assigned_and_published_certification(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $assigned = Certification::factory()->published()->create();
        $this->assignCoach($assigned, $coach);
        $notAssigned = Certification::factory()->published()->create();
        $assignedButArchived = Certification::factory()->archived()->create();
        $this->assignCoach($assignedButArchived, $coach);

        $this->assertTrue($this->policy->view($coach, QaThread::factory()->for($assigned)->create()));
        $this->assertFalse($this->policy->view($coach, QaThread::factory()->for($notAssigned)->create()));
        $this->assertFalse($this->policy->view($coach, QaThread::factory()->for($assignedButArchived)->create()));
    }

    public function test_admin_can_view_thread_of_any_certification(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $archived = QaThread::factory()->for(Certification::factory()->archived())->create();

        $this->assertTrue($this->policy->view($admin, $archived));
    }

    // create(No.2投稿は受講生のみ)

    public function test_only_student_can_create_thread(): void
    {
        $this->assertTrue($this->policy->create(User::factory()->student()->inProgress()->create()));
        $this->assertFalse($this->policy->create(User::factory()->coach()->inProgress()->create()));
        $this->assertFalse($this->policy->create(User::factory()->admin()->inProgress()->create()));
    }

    // update(No.3編集は本人のみ（管理者も不可）)

    public function test_only_author_can_update_thread(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $admin = User::factory()->admin()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();

        $this->assertTrue($this->policy->update($author, $thread));
        $this->assertFalse($this->policy->update($other, $thread));
        $this->assertFalse($this->policy->update($admin, $thread));
    }

    // delete(No.4削除は本人（回答0件のときのみ）・管理者はいつでも)

    public function test_author_can_delete_thread_without_replies(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();

        $this->assertTrue($this->policy->delete($author, $thread));
    }

    public function test_author_cannot_delete_thread_with_replies(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();
        QaReply::factory()->for($thread, 'thread')->create();

        $this->assertFalse($this->policy->delete($author, $thread));
    }

    public function test_admin_can_delete_thread_even_with_replies(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $thread = QaThread::factory()->create();
        QaReply::factory()->for($thread, 'thread')->create();

        $this->assertTrue($this->policy->delete($admin, $thread));
    }

    public function test_other_student_and_coach_cannot_delete_thread(): void
    {
        $thread = QaThread::factory()->create();

        $this->assertFalse($this->policy->delete(User::factory()->student()->inProgress()->create(), $thread));
        $this->assertFalse($this->policy->delete(User::factory()->coach()->inProgress()->create(), $thread));
    }

    // resolve / unresolve(No.5解決マークは本人のみ（管理者も不可）)
    public function test_only_author_can_resolve_and_unresolve(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $admin = User::factory()->admin()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();

        $this->assertTrue($this->policy->resolve($author, $thread));
        $this->assertTrue($this->policy->unresolve($author, $thread));
        $this->assertFalse($this->policy->resolve($other, $thread));
        $this->assertFalse($this->policy->unresolve($other, $thread));
        $this->assertFalse($this->policy->resolve($admin, $thread));
        $this->assertFalse($this->policy->unresolve($admin, $thread));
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
