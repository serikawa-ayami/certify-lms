<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 質問掲示板のスレッド編集(GET /qa-board/{thread}/edit・PATCH /qa-board/{thread})を検証する Feature テスト。
 * 編集画面・更新される内容(資格は変わらない)・移動先とメッセージ・入力エラー・編集できないユーザーを確認する。
 */
class UpdateTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 編集画面 ----------

    public function test_author_can_open_edit_screen(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create(['title' => '編集前のタイトル']);

        $response = $this->actingAs($author)->get(route('qa-board.edit', $thread));

        $response->assertOk();
        $response->assertSee('編集前のタイトル');
    }

    public function test_other_student_cannot_open_edit_screen(): void
    {
        $thread = QaThread::factory()->create();
        $other = User::factory()->student()->inProgress()->create();

        $this->actingAs($other)->get(route('qa-board.edit', $thread))->assertForbidden();
    }

    // ---------- 更新 ----------

    public function test_author_can_update_title_and_body(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();

        $response = $this->actingAs($author)->patch(route('qa-board.update', $thread), [
            'title' => '更新後のタイトル',
            'body' => '更新後の本文',
        ]);

        $response->assertRedirect(route('qa-board.show', $thread));
        $response->assertSessionHas('success', '質問を更新しました。');
        $thread->refresh();
        $this->assertSame('更新後のタイトル', $thread->title);
        $this->assertSame('更新後の本文', $thread->body);
    }

    public function test_certification_is_not_changed_even_if_sent(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $original = Certification::factory()->published()->create();
        $thread = QaThread::factory()->for($author)->for($original)->create();
        $another = Certification::factory()->published()->create();

        // 編集フォームに資格の欄はないが、certification_id をこっそり付けて送っても資格は変わらない
        $this->actingAs($author)->patch(route('qa-board.update', $thread), [
            'title' => '更新後のタイトル',
            'body' => '本文',
            'certification_id' => $another->id,
        ]);

        // タイトルは更新されるが、資格は元のまま
        $thread->refresh();
        $this->assertSame('更新後のタイトル', $thread->title);
        $this->assertSame($original->id, $thread->certification_id);
    }

    // ---------- 入力エラー ----------

    public function test_invalid_input_shows_error_messages_and_does_not_update(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create(['title' => '編集前のタイトル']);

        $response = $this->actingAs($author)->patch(route('qa-board.update', $thread), [
            'title' => '',
            'body' => str_repeat('あ', 5001),
        ]);

        $response->assertSessionHasErrors([
            'title' => 'タイトル を入力してください。',
            'body' => '本文 は 5000 文字以内で入力してください。',
        ]);
        $this->assertSame('編集前のタイトル', $thread->refresh()->title);
    }

    // ---------- 編集できないユーザー ----------

    public function test_other_student_cannot_update_thread(): void
    {
        $thread = QaThread::factory()->create(['title' => '編集前のタイトル']);
        $other = User::factory()->student()->inProgress()->create();

        $this->actingAs($other)->patch(route('qa-board.update', $thread), [
            'title' => '書き換え',
            'body' => '書き換え',
        ])->assertForbidden();

        $this->assertSame('編集前のタイトル', $thread->refresh()->title);
    }

    public function test_coach_cannot_update_thread(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $thread = QaThread::factory()->create(['title' => '編集前のタイトル']);

        $this->actingAs($coach)->patch(route('qa-board.update', $thread), [
            'title' => '書き換え',
            'body' => '書き換え',
        ])->assertForbidden();

        $this->assertSame('編集前のタイトル', $thread->refresh()->title);
    }
}
