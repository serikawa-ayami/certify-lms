<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 質問掲示板の一覧(GET /qa-board)を検証する Feature テスト。
 * 見られる範囲・並び順・絞り込み・ページ移動・入力エラー・アクセスできないユーザーを確認する。
 */
class IndexTest extends TestCase
{
    use RefreshDatabase;

    // ---------- 見られる範囲 ----------

    public function test_student_sees_threads_of_published_certifications_only(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $published = QaThread::factory()->for(Certification::factory()->published())->create(['title' => '公開中の資格の質問']);
        QaThread::factory()->for(Certification::factory()->draft())->create(['title' => '下書きの資格の質問']);
        QaThread::factory()->for(Certification::factory()->archived())->create(['title' => 'アーカイブの資格の質問']);

        $response = $this->actingAs($student)->get(route('qa-board.index'));

        $response->assertOk();
        $response->assertSee('公開中の資格の質問');
        $response->assertDontSee('下書きの資格の質問');
        $response->assertDontSee('アーカイブの資格の質問');
        $this->assertSame([$published->id], $this->threadIds($response));
    }

    public function test_coach_sees_threads_of_assigned_and_published_certifications_only(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $assigned = Certification::factory()->published()->create();
        $this->assignCoach($assigned, $coach);
        $assignedButArchived = Certification::factory()->archived()->create();
        $this->assignCoach($assignedButArchived, $coach);

        $visible = QaThread::factory()->for($assigned)->create();
        QaThread::factory()->for(Certification::factory()->published())->create();
        QaThread::factory()->for($assignedButArchived)->create();

        $response = $this->actingAs($coach)->get(route('qa-board.index'));

        $response->assertOk();
        $this->assertSame([$visible->id], $this->threadIds($response));
    }

    // ---------- 並び順・ページ移動 ----------

    public function test_threads_are_ordered_newest_first(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $old = QaThread::factory()->create(['created_at' => now()->subDays(2)]);
        $new = QaThread::factory()->create(['created_at' => now()]);
        $middle = QaThread::factory()->create(['created_at' => now()->subDay()]);

        $response = $this->actingAs($student)->get(route('qa-board.index'));

        $this->assertSame([$new->id, $middle->id, $old->id], $this->threadIds($response));
    }

    public function test_index_shows_20_threads_per_page_and_keeps_filters_on_next_page(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        QaThread::factory()->count(21)->create(['title' => 'Laravel の質問']);

        $response = $this->actingAs($student)->get(route('qa-board.index', ['keyword' => 'Laravel']));

        $response->assertOk();
        $threads = $response->viewData('threads');
        $this->assertCount(20, $threads->items());
        $this->assertSame(21, $threads->total());
        // 次のページへのリンクにも、絞り込み条件(keyword)が付いている
        $this->assertStringContainsString('keyword=Laravel', $threads->nextPageUrl());
    }

    // ---------- 絞り込み ----------

    public function test_keyword_matches_title_or_body(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $inTitle = QaThread::factory()->create(['title' => 'Eloquent について', 'body' => '本文']);
        $inBody = QaThread::factory()->create(['title' => 'タイトル', 'body' => 'Eloquent のリレーションが分かりません']);
        QaThread::factory()->create(['title' => '関係ない質問', 'body' => '関係ない本文']);

        $response = $this->actingAs($student)->get(route('qa-board.index', ['keyword' => 'Eloquent']));

        $ids = $this->threadIds($response);
        $this->assertCount(2, $ids);
        $this->assertContains($inTitle->id, $ids);
        $this->assertContains($inBody->id, $ids);
    }

    public function test_keyword_and_certification_are_combined_with_and(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certA = Certification::factory()->published()->create();
        $certB = Certification::factory()->published()->create();
        $match = QaThread::factory()->for($certA)->create(['title' => 'Eloquent について', 'body' => '本文']);
        // タイトルにキーワードはあるが、資格が違うので表示されない
        // (「タイトル または 本文」をかっこでまとめていないと、資格の条件が本文の側にしか効かず表示されてしまう)
        QaThread::factory()->for($certB)->create(['title' => 'Eloquent について', 'body' => '本文']);

        $response = $this->actingAs($student)->get(route('qa-board.index', [
            'keyword' => 'Eloquent',
            'certification_id' => $certA->id,
        ]));

        $this->assertSame([$match->id], $this->threadIds($response));
    }

    public function test_keyword_search_does_not_show_threads_of_unpublished_certifications(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $visible = QaThread::factory()->for(Certification::factory()->published())->create(['title' => 'タイトル', 'body' => 'Eloquent の質問']);
        // 本文にキーワードはあるが、資格がアーカイブなので表示されない
        // (かっこでまとめていないと、「見られる範囲」の条件が本文の側に効かず表示されてしまう)
        QaThread::factory()->for(Certification::factory()->archived())->create(['title' => 'タイトル', 'body' => 'Eloquent の質問']);

        $response = $this->actingAs($student)->get(route('qa-board.index', ['keyword' => 'Eloquent']));

        $this->assertSame([$visible->id], $this->threadIds($response));
    }

    public function test_status_filter_shows_only_matching_threads(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $unresolved = QaThread::factory()->unresolved()->create();
        $resolved = QaThread::factory()->resolved()->create();

        $this->assertSame(
            [$unresolved->id],
            $this->threadIds($this->actingAs($student)->get(route('qa-board.index', ['status' => 'unresolved']))),
        );
        $this->assertSame(
            [$resolved->id],
            $this->threadIds($this->actingAs($student)->get(route('qa-board.index', ['status' => 'resolved']))),
        );
    }

    public function test_certification_filter_shows_only_threads_of_that_certification(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certA = Certification::factory()->published()->create();
        $threadA = QaThread::factory()->for($certA)->create();
        QaThread::factory()->for(Certification::factory()->published())->create();

        $response = $this->actingAs($student)->get(route('qa-board.index', ['certification_id' => $certA->id]));

        $this->assertSame([$threadA->id], $this->threadIds($response));
    }

    public function test_empty_state_is_shown_when_no_threads_match(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        QaThread::factory()->create(['title' => 'タイトル', 'body' => '本文']);

        $response = $this->actingAs($student)->get(route('qa-board.index', ['keyword' => '存在しない言葉']));

        $response->assertOk();
        $response->assertSee('該当する質問はまだありません');
    }

    // ---------- 資格チップの選択肢 ----------

    public function test_certification_options_for_student_are_published_certifications(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $published = Certification::factory()->published()->create();
        Certification::factory()->draft()->create();
        Certification::factory()->archived()->create();

        $response = $this->actingAs($student)->get(route('qa-board.index'));

        $this->assertSame([$published->id], $response->viewData('certifications')->pluck('id')->all());
    }

    public function test_certification_options_for_coach_are_assigned_and_published_certifications(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $assigned = Certification::factory()->published()->create();
        $this->assignCoach($assigned, $coach);
        $assignedButArchived = Certification::factory()->archived()->create();
        $this->assignCoach($assignedButArchived, $coach);
        Certification::factory()->published()->create();

        $response = $this->actingAs($coach)->get(route('qa-board.index'));

        $this->assertSame([$assigned->id], $response->viewData('certifications')->pluck('id')->all());
    }

    // ---------- 入力エラー ----------

    public function test_invalid_status_is_rejected(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $response = $this->actingAs($student)->get(route('qa-board.index', ['status' => 'closed']));

        $response->assertSessionHasErrors(['status' => '選択された 解決状態 は無効です。']);
    }

    public function test_unknown_certification_id_is_rejected(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $response = $this->actingAs($student)->get(route('qa-board.index', ['certification_id' => (string) Str::ulid()]));

        $response->assertSessionHasErrors('certification_id');
    }

    public function test_keyword_longer_than_100_characters_is_rejected(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $response = $this->actingAs($student)->get(route('qa-board.index', ['keyword' => str_repeat('あ', 101)]));

        $response->assertSessionHasErrors(['keyword' => 'キーワード は 100 文字以内で入力してください。']);
    }

    // ---------- アクセスできないユーザー ----------

    public function test_graduated_student_cannot_access_index(): void
    {
        $student = User::factory()->student()->graduated()->create();

        $this->actingAs($student)->get(route('qa-board.index'))->assertForbidden();
    }

    public function test_admin_cannot_access_public_index(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();

        $this->actingAs($admin)->get(route('qa-board.index'))->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('qa-board.index'))->assertRedirect(route('login'));
    }

    /**
     * 画面に渡した一覧のスレッド ID を、表示順のまま取り出す。
     *
     * @return array<int, string>
     */
    private function threadIds($response): array
    {
        return collect($response->viewData('threads')->items())->pluck('id')->all();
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
