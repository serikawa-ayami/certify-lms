<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Http\Requests\QaThread\IndexRequest;
use App\Http\Requests\QaThread\StoreRequest;
use App\Http\Requests\QaThread\UpdateRequest;
use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;
use App\UseCases\QaThread\DestroyAction;
use App\UseCases\QaThread\IndexAction;
use App\UseCases\QaThread\ResolveAction;
use App\UseCases\QaThread\ShowAction;
use App\UseCases\QaThread\StoreAction;
use App\UseCases\QaThread\UnresolveAction;
use App\UseCases\QaThread\UpdateAction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 質問掲示板のスレッドの Controller。
 * 受講生・コーチ(公開側 /qa-board)と管理者(管理者画面 /admin/qa-board)で共通で使う。
 * 画面の出し分けは Blade 側でルート名(admin.*)を見て行う。
 */
class QaThreadController extends Controller
{
    public function index(IndexRequest $request, IndexAction $action): View
    {
        $viewer = $request->user();
        $filters = $request->filters();

        $threads = $action(
            viewer: $viewer,
            keyword: $filters['keyword'],
            status: $filters['status'],
            certificationId: $filters['certification_id'],
        );

        return view('qa-thread.index', [
            'threads' => $threads,
            'filters' => $filters,
            'certifications' => $this->certificationOptions($viewer),
            'publishedStatus' => CertificationStatus::Published,
        ]);
    }

    public function show(QaThread $thread, ShowAction $action): View
    {
        // 担当外・公開停止中の資格のスレッドは、URL を直接開いても 403 にする
        $this->authorize('view', $thread);

        return view('qa-thread.show', [
            'thread' => $action($thread),
        ]);
    }

    public function create(): View
    {
        // 投稿画面を開くだけのときも確認する(コーチが URL を直接開いても 403 にする)
        $this->authorize('create', QaThread::class);

        return view('qa-thread.create', [
            // 投稿できる資格は公開中の資格すべて(受講登録していない資格でも質問できる)
            'certifications' => Certification::query()->published()->orderBy('name')->get(),
        ]);
    }

    public function store(StoreRequest $request, StoreAction $action): RedirectResponse
    {
        $thread = $action($request->user(), $request->validated());

        return redirect()
            ->route('qa-board.show', $thread)
            ->with('success', '質問を投稿しました。');
    }

    public function edit(QaThread $thread): View
    {
        // 編集画面を開くだけのときも確認する(他人のスレッドの編集画面は、URL を直接開いても 403 にする)
        $this->authorize('update', $thread);

        return view('qa-thread.edit', [
            'thread' => $thread->load('certification'),
        ]);
    }

    public function update(UpdateRequest $request, QaThread $thread, UpdateAction $action): RedirectResponse
    {
        $action($thread, $request->validated());

        return redirect()
            ->route('qa-board.show', $thread)
            ->with('success', '質問を更新しました。');
    }

    /**
     * スレッドの削除。公開側(投稿者本人)と管理者画面(管理者)の両方のルートから呼ばれる。
     * 削除したスレッドの詳細は存在しないため、呼ばれた側の一覧へ戻す。
     */
    public function destroy(Request $request, QaThread $thread, DestroyAction $action): RedirectResponse
    {
        $this->authorize('delete', $thread);

        $action($thread);

        // 管理者画面(admin.qa-board.destroy)から呼ばれたときは、管理者の一覧へ戻す
        $indexRoute = $request->routeIs('admin.*') ? 'admin.qa-board.index' : 'qa-board.index';

        return redirect()
            ->route($indexRoute)
            ->with('success', '質問を削除しました。');
    }

    /**
     * スレッドを「解決済」にする。入力項目がないため FormRequest は使わず、ここで投稿者本人かを確認する。
     */
    public function resolve(QaThread $thread, ResolveAction $action): RedirectResponse
    {
        $this->authorize('resolve', $thread);

        $action($thread);

        return redirect()
            ->route('qa-board.show', $thread)
            ->with('success', '解決済にしました。');
    }

    /**
     * スレッドを「未解決」に戻す。入力項目がないため FormRequest は使わず、ここで投稿者本人かを確認する。
     */
    public function unresolve(QaThread $thread, UnresolveAction $action): RedirectResponse
    {
        $this->authorize('unresolve', $thread);

        $action($thread);

        return redirect()
            ->route('qa-board.show', $thread)
            ->with('success', '未解決に戻しました。');
    }

    /**
     * 一覧の「資格チップ」に並べる資格。見られるスレッドの範囲と合わせる。
     *
     * - 管理者: 全資格(公開停止中の資格には、画面で「(アーカイブ)」などのラベルが付く)
     * - コーチ: 担当している資格のうち、公開中の資格
     * - 受講生: 公開中の資格
     *
     * @return Collection<int, Certification>
     */
    private function certificationOptions(User $viewer): Collection
    {
        $query = Certification::query()->orderBy('name');

        return match ($viewer->role) {
            UserRole::Admin => $query->get(),
            UserRole::Coach => $query->published()->assignedTo($viewer)->get(),
            default => $query->published()->get(),
        };
    }
}
