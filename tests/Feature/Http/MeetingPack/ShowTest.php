<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 面談パック管理の詳細（GET /admin/meeting-packs/{plan}）を検証する Feature テスト。
 * 表示内容・見られるユーザー・存在しないパックの 404 を確認する。
 */
class ShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_pack_with_creator_and_updater(): void
    {
        $admin = User::factory()->admin()->create();
        $creator = User::factory()->admin()->create(['name' => '作成した管理者']);
        $updater = User::factory()->admin()->create(['name' => '更新した管理者']);
        $pack = MeetingPack::factory()->create([
            'name' => '5 回パック',
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $updater->id,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.show', $pack));

        $response->assertOk();
        $response->assertSee('5 回パック');
        $response->assertSee('作成した管理者');
        $response->assertSee('更新した管理者');
        // 購入の仕組みはまだないため、購入履歴は「まだありません」と表示される
        $response->assertSee('この SKU の購入はまだありません');
    }

    public function test_admin_can_view_pack_in_every_status(): void
    {
        $admin = User::factory()->admin()->create();

        foreach ([MeetingPack::factory()->draft(), MeetingPack::factory()->published(), MeetingPack::factory()->archived()] as $factory) {
            $this->actingAs($admin)->get(route('admin.meeting-packs.show', $factory->create()))->assertOk();
        }
    }

    public function test_student_and_coach_cannot_view_pack(): void
    {
        $pack = MeetingPack::factory()->published()->create();

        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.meeting-packs.show', $pack))->assertForbidden();
        }
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $pack = MeetingPack::factory()->create();

        $this->get(route('admin.meeting-packs.show', $pack))->assertRedirect(route('login'));
    }

    public function test_unknown_pack_returns_404(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.meeting-packs.show', (string) Str::ulid()))->assertNotFound();
    }
}
