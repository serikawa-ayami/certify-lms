<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 面談パックの状態の切り替え（公開する / アーカイブ / 下書きへ戻す）を検証する Feature テスト。
 * 正しい状態からは切り替わり、合わない状態からは 409（元の画面に戻して error）で状態が変わらないこと、
 * 管理者以外は 403 になることを確認する。
 */
class StatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 正しい状態からの切り替え ----------

    public function test_admin_can_publish_draft_pack(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->draft()->create();

        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.publish', $pack));

        $response->assertRedirect(route('admin.meeting-packs.show', $pack));
        $response->assertSessionHas('success', '面談パックを公開しました。');
        $pack->refresh();
        $this->assertSame(MeetingPackStatus::Published, $pack->status);
        $this->assertSame($admin->id, $pack->updated_by_user_id);
    }

    public function test_admin_can_archive_published_pack(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->published()->create();

        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.archive', $pack));

        $response->assertRedirect(route('admin.meeting-packs.show', $pack));
        $response->assertSessionHas('success', '面談パックをアーカイブしました。');
        $pack->refresh();
        $this->assertSame(MeetingPackStatus::Archived, $pack->status);
        $this->assertSame($admin->id, $pack->updated_by_user_id);
    }

    public function test_admin_can_unarchive_archived_pack(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->archived()->create();

        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.unarchive', $pack));

        $response->assertRedirect(route('admin.meeting-packs.show', $pack));
        $response->assertSessionHas('success', '面談パックを下書きに戻しました。');
        $pack->refresh();
        $this->assertSame(MeetingPackStatus::Draft, $pack->status);
        $this->assertSame($admin->id, $pack->updated_by_user_id);
    }

    public function test_full_lifecycle_draft_published_archived_draft_published(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->draft()->create();

        // 新設 → 販売 → 終売 → 下書きに戻して → もう一度販売
        $this->actingAs($admin)->post(route('admin.meeting-packs.publish', $pack));
        $this->actingAs($admin)->post(route('admin.meeting-packs.archive', $pack));
        $this->actingAs($admin)->post(route('admin.meeting-packs.unarchive', $pack));
        $this->actingAs($admin)->post(route('admin.meeting-packs.publish', $pack));

        $this->assertSame(MeetingPackStatus::Published, $pack->refresh()->status);
    }

    // ---------- 合わない状態からの切り替え（409） ----------

    public function test_publish_from_published_or_archived_is_rejected(): void
    {
        $this->assertRejected('publish', MeetingPack::factory()->published(), '下書きの面談パックのみ公開できます。');
        $this->assertRejected('publish', MeetingPack::factory()->archived(), '下書きの面談パックのみ公開できます。');
    }

    public function test_archive_from_draft_or_archived_is_rejected(): void
    {
        $this->assertRejected('archive', MeetingPack::factory()->draft(), '公開中の面談パックのみアーカイブできます。');
        $this->assertRejected('archive', MeetingPack::factory()->archived(), '公開中の面談パックのみアーカイブできます。');
    }

    public function test_unarchive_from_draft_or_published_is_rejected(): void
    {
        $this->assertRejected('unarchive', MeetingPack::factory()->draft(), 'アーカイブ済みの面談パックのみ下書きに戻せます。');
        $this->assertRejected('unarchive', MeetingPack::factory()->published(), 'アーカイブ済みの面談パックのみ下書きに戻せます。');
    }

    // ---------- 管理者以外 ----------

    public function test_student_and_coach_cannot_change_status(): void
    {
        $draft = MeetingPack::factory()->draft()->create();
        $published = MeetingPack::factory()->published()->create();
        $archived = MeetingPack::factory()->archived()->create();

        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->post(route('admin.meeting-packs.publish', $draft))->assertForbidden();
            $this->actingAs($user)->post(route('admin.meeting-packs.archive', $published))->assertForbidden();
            $this->actingAs($user)->post(route('admin.meeting-packs.unarchive', $archived))->assertForbidden();
        }

        $this->assertSame(MeetingPackStatus::Draft, $draft->refresh()->status);
        $this->assertSame(MeetingPackStatus::Published, $published->refresh()->status);
        $this->assertSame(MeetingPackStatus::Archived, $archived->refresh()->status);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $pack = MeetingPack::factory()->draft()->create();

        $this->post(route('admin.meeting-packs.publish', $pack))->assertRedirect(route('login'));
        $this->assertSame(MeetingPackStatus::Draft, $pack->refresh()->status);
    }

    /**
     * 合わない状態のパックに操作を送ると、元の画面（詳細）に戻されて error のメッセージが出て、状態が変わらないことを確かめる。
     *
     * @param string $operation publish / archive / unarchive のどれか
     * @param Factory<MeetingPack> $factory 状態を決めたファクトリ
     * @param string $message 表示されるはずのメッセージ
     */
    private function assertRejected(string $operation, $factory, string $message): void
    {
        $admin = User::factory()->admin()->create();
        $pack = $factory->create();
        $before = $pack->status;
        $showUrl = route('admin.meeting-packs.show', $pack);

        // 詳細画面から押した想定（Handler は「元の画面」に戻すため、from で元の画面を指定する）
        $response = $this->actingAs($admin)->from($showUrl)->post(route("admin.meeting-packs.{$operation}", $pack));

        $response->assertRedirect($showUrl);
        $response->assertSessionHas('error', $message);
        $this->assertSame($before, $pack->refresh()->status);
    }
}
