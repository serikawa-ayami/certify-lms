<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 質問掲示板のスレッド投稿(GET /qa-board/create・POST /qa-board)を検証する Feature テスト。
 * 投稿画面・保存される内容・移動先とメッセージ・入力エラー・投稿できないユーザーを確認する。
 */
class StoreTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 投稿画面 ----------

    public function test_student_can_open_create_screen_with_published_certifications(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $published = Certification::factory()->published()->create();
        Certification::factory()->draft()->create();
        Certification::factory()->archived()->create();

        $response = $this->actingAs($student)->get(route('qa-board.create'));

        $response->assertOk();
        $this->assertSame([$published->id], $response->viewData('certifications')->pluck('id')->all());
    }

    public function test_coach_cannot_open_create_screen(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();

        $this->actingAs($coach)->get(route('qa-board.create'))->assertForbidden();
    }

    // ---------- 保存 ----------

    public function test_student_can_post_thread(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();

        $response = $this->actingAs($student)->post(route('qa-board.store'), [
            'certification_id' => $certification->id,
            'title' => '質問のタイトル',
            'body' => '質問の本文',
        ]);

        $thread = QaThread::query()->sole();
        $response->assertRedirect(route('qa-board.show', $thread));
        $response->assertSessionHas('success', '質問を投稿しました。');
        $this->assertSame($student->id, $thread->user_id);
        $this->assertSame($certification->id, $thread->certification_id);
        $this->assertSame('質問のタイトル', $thread->title);
        $this->assertSame('質問の本文', $thread->body);
        // 投稿した時点では「未解決」で、解決した日時は空
        $this->assertSame(QaThreadStatus::Open, $thread->status);
        $this->assertNull($thread->resolved_at);
    }

    public function test_author_is_logged_in_user_even_if_user_id_is_sent(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();

        // フォームに他人の user_id を付けて送っても、投稿者はログイン中のユーザーになる
        $this->actingAs($student)->post(route('qa-board.store'), [
            'certification_id' => Certification::factory()->published()->create()->id,
            'title' => 'タイトル',
            'body' => '本文',
            'user_id' => $other->id,
        ]);

        $this->assertSame($student->id, QaThread::query()->sole()->user_id);
    }

    public function test_title_of_200_and_body_of_5000_characters_can_be_posted(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $response = $this->actingAs($student)->post(route('qa-board.store'), [
            'certification_id' => Certification::factory()->published()->create()->id,
            'title' => str_repeat('あ', 200),
            'body' => str_repeat('あ', 5000),
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame(1, QaThread::query()->count());
    }

    // ---------- 入力エラー ----------

    public function test_required_fields_show_error_messages(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $response = $this->actingAs($student)->post(route('qa-board.store'), []);

        $response->assertSessionHasErrors([
            'certification_id' => '資格を選択してください。',
            'title' => 'タイトル を入力してください。',
            'body' => '本文 を入力してください。',
        ]);
        $this->assertSame(0, QaThread::query()->count());
    }

    public function test_too_long_title_and_body_show_error_messages(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $response = $this->actingAs($student)->post(route('qa-board.store'), [
            'certification_id' => Certification::factory()->published()->create()->id,
            'title' => str_repeat('あ', 201),
            'body' => str_repeat('あ', 5001),
        ]);

        $response->assertSessionHasErrors([
            'title' => 'タイトル は 200 文字以内で入力してください。',
            'body' => '本文 は 5000 文字以内で入力してください。',
        ]);
        $this->assertSame(0, QaThread::query()->count());
    }

    public function test_certification_that_is_not_published_is_rejected(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $archived = Certification::factory()->archived()->create();

        $response = $this->actingAs($student)->post(route('qa-board.store'), [
            'certification_id' => $archived->id,
            'title' => 'タイトル',
            'body' => '本文',
        ]);

        $response->assertSessionHasErrors(['certification_id' => '選択された 資格 は無効です。']);
        $this->assertSame(0, QaThread::query()->count());
    }

    // ---------- 投稿できないユーザー ----------

    public function test_coach_cannot_post_thread(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();

        $this->actingAs($coach)->post(route('qa-board.store'), [
            'certification_id' => Certification::factory()->published()->create()->id,
            'title' => 'タイトル',
            'body' => '本文',
        ])->assertForbidden();

        $this->assertSame(0, QaThread::query()->count());
    }

    public function test_graduated_student_cannot_post_thread(): void
    {
        $student = User::factory()->student()->graduated()->create();

        $this->actingAs($student)->post(route('qa-board.store'), [
            'certification_id' => Certification::factory()->published()->create()->id,
            'title' => 'タイトル',
            'body' => '本文',
        ])->assertForbidden();

        $this->assertSame(0, QaThread::query()->count());
    }
}
