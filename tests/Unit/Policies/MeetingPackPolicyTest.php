<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\MeetingPack;
use App\Models\User;
use App\Policies\MeetingPackPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 面談パック管理の認可（表①：ロール別）のテスト。
 * 管理者はすべての操作ができ、受講生・コーチはすべての操作ができないことを確かめる。
 */
class MeetingPackPolicyTest extends TestCase
{
    use RefreshDatabase;

    /** 管理者は、下書き・公開中・アーカイブのどの状態のパックでも、すべての操作が許可される */
    public function test_admin_can_perform_all_meeting_pack_operations_in_any_status(): void
    {
        $admin = User::factory()->admin()->create();
        $policy = new MeetingPackPolicy;

        $this->assertTrue($policy->viewAny($admin));
        $this->assertTrue($policy->create($admin));

        $packs = [
            MeetingPack::factory()->draft()->create(),
            MeetingPack::factory()->published()->create(),
            MeetingPack::factory()->archived()->create(),
        ];

        foreach ($packs as $pack) {
            $this->assertTrue($policy->view($admin, $pack));
            $this->assertTrue($policy->update($admin, $pack));
            $this->assertTrue($policy->delete($admin, $pack));
            $this->assertTrue($policy->publish($admin, $pack));
            $this->assertTrue($policy->archive($admin, $pack));
            $this->assertTrue($policy->unarchive($admin, $pack));
        }
    }

    /** 公開中のパックの削除も、Policy では許可する（公開中は削除できないという判断は Action で 409 にするため） */
    public function test_admin_delete_of_published_pack_is_not_blocked_by_policy(): void
    {
        $admin = User::factory()->admin()->create();
        $published = MeetingPack::factory()->published()->create();

        $this->assertTrue((new MeetingPackPolicy)->delete($admin, $published));
    }

    /** 受講生・コーチは、面談パック管理のすべての操作が拒否される */
    public function test_coach_and_student_cannot_perform_any_meeting_pack_operation(): void
    {
        $coach = User::factory()->coach()->create();
        $student = User::factory()->student()->create();
        $pack = MeetingPack::factory()->published()->create();
        $policy = new MeetingPackPolicy;

        foreach ([$coach, $student] as $user) {
            $this->assertFalse($policy->viewAny($user));
            $this->assertFalse($policy->view($user, $pack));
            $this->assertFalse($policy->create($user));
            $this->assertFalse($policy->update($user, $pack));
            $this->assertFalse($policy->delete($user, $pack));
            $this->assertFalse($policy->publish($user, $pack));
            $this->assertFalse($policy->archive($user, $pack));
            $this->assertFalse($policy->unarchive($user, $pack));
        }
    }

    /** 画面の @can（$user->can）から呼んだときに、MeetingPackPolicy のルールが使われることを確かめる */
    public function test_can_check_uses_meeting_pack_policy(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();
        $pack = MeetingPack::factory()->draft()->create();

        $this->assertTrue($admin->can('update', $pack));
        $this->assertFalse($student->can('update', $pack));
    }
}
