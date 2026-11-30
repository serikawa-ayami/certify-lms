<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use App\Policies\QaReplyPolicy;
use App\Policies\QaThreadPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * QaReplyPolicy の認可ルール(S-B-01 シート「認可ルールの設計」No.6〜9)を検証する Unit テスト。
 */
class QaReplyPolicyTest extends TestCase
{
    use RefreshDatabase;

    private QaReplyPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new QaReplyPolicy(new QaThreadPolicy);
    }

    // create(No.6・No.9回答は受講生・担当コーチ（解決済にも可）、管理者は不可)

    public function test_student_can_reply_to_thread_of_published_certification(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for(Certification::factory()->published())->create();

        $this->assertTrue($this->policy->create($student, $thread));
    }

    public function test_student_can_reply_to_resolved_thread(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->resolved()->for(Certification::factory()->published())->create();

        $this->assertTrue($this->policy->create($student, $thread));
    }

    public function test_coach_can_reply_only_to_assigned_certification(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $assigned = Certification::factory()->published()->create();
        $this->assignCoach($assigned, $coach);
        $notAssigned = Certification::factory()->published()->create();

        $this->assertTrue($this->policy->create($coach, QaThread::factory()->for($assigned)->create()));
        $this->assertFalse($this->policy->create($coach, QaThread::factory()->for($notAssigned)->create()));
    }

    public function test_admin_cannot_reply(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $thread = QaThread::factory()->for(Certification::factory()->published())->create();

        $this->assertFalse($this->policy->create($admin, $thread));
    }

    // update(No.7回答の編集は本人のみ)
    public function test_only_author_can_update_reply(): void
    {
        $author = User::factory()->coach()->inProgress()->create();
        $other = User::factory()->coach()->inProgress()->create();
        $admin = User::factory()->admin()->inProgress()->create();
        $reply = QaReply::factory()->for($author)->create();

        $this->assertTrue($this->policy->update($author, $reply));
        $this->assertFalse($this->policy->update($other, $reply));
        $this->assertFalse($this->policy->update($admin, $reply));
    }

    // delete(No.8回答の削除は本人と管理者)

    public function test_author_and_admin_can_delete_reply(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $admin = User::factory()->admin()->inProgress()->create();
        $reply = QaReply::factory()->for($author)->create();

        $this->assertTrue($this->policy->delete($author, $reply));
        $this->assertTrue($this->policy->delete($admin, $reply));
        $this->assertFalse($this->policy->delete($other, $reply));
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
