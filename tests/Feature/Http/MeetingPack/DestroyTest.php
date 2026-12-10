<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 面談パックの削除（DELETE /admin/meeting-packs/{plan}）を検証する Feature テスト。
 * 下書き・アーカイブは物理削除できること、公開中は 409（元の画面に戻して error）で残ること、
 * 管理者以外は 403 になることを確認する。
 */
class DestroyTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 削除できる ----------

    public function test_admin_can_delete_draft_pack_and_is_redirected_to_index(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->draft()->create();

        $response = $this->actingAs($admin)->delete(route('admin.meeting-packs.destroy', $pack));

        $response->assertRedirect(route('admin.meeting-packs.index'));
        $response->assertSessionHas('success', '面談パックを削除しました。');
        // 物理削除：DB の行そのものがなくなる
        $this->assertModelMissing($pack);
    }

    public function test_admin_can_delete_archived_pack(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->archived()->create();

        $this->actingAs($admin)->delete(route('admin.meeting-packs.destroy', $pack));

        $this->assertModelMissing($pack);
    }

    public function test_only_the_selected_pack_is_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $target = MeetingPack::factory()->draft()->create();
        $other = MeetingPack::factory()->draft()->create();

        $this->actingAs($admin)->delete(route('admin.meeting-packs.destroy', $target));

        $this->assertModelMissing($target);
        $this->assertModelExists($other);
    }

    // ---------- 削除できない（409） ----------

    public function test_published_pack_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->published()->create();
        $showUrl = route('admin.meeting-packs.show', $pack);

        // 詳細画面から押した想定（Handler は「元の画面」に戻すため、from で元の画面を指定する）
        $response = $this->actingAs($admin)->from($showUrl)->delete(route('admin.meeting-packs.destroy', $pack));

        $response->assertRedirect($showUrl);
        $response->assertSessionHas('error', '公開中の面談パックは削除できません。');
        $this->assertModelExists($pack);
    }

    // ---------- 管理者以外 ----------

    public function test_student_and_coach_cannot_delete_pack(): void
    {
        $pack = MeetingPack::factory()->draft()->create();

        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->delete(route('admin.meeting-packs.destroy', $pack))->assertForbidden();
        }

        $this->assertModelExists($pack);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $pack = MeetingPack::factory()->draft()->create();

        $this->delete(route('admin.meeting-packs.destroy', $pack))->assertRedirect(route('login'));
        $this->assertModelExists($pack);
    }
}
