<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MeetingPack\IndexRequest;
use App\Http\Requests\MeetingPack\StoreRequest;
use App\Http\Requests\MeetingPack\UpdateRequest;
use App\Models\MeetingPack;
use App\UseCases\MeetingPack\ArchiveAction;
use App\UseCases\MeetingPack\DestroyAction;
use App\UseCases\MeetingPack\IndexAction;
use App\UseCases\MeetingPack\PublishAction;
use App\UseCases\MeetingPack\ShowAction;
use App\UseCases\MeetingPack\StoreAction;
use App\UseCases\MeetingPack\UnarchiveAction;
use App\UseCases\MeetingPack\UpdateAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * 管理者用の面談パック管理画面の Controller。
 * 画面（meeting-pack/management/）とルート（/admin/meeting-packs/{plan}）が $plan / {plan} という名前を使っているため、
 * 引数名も $plan に合わせる（名前が違うと、URL の {plan} からパックを探す仕組みが働かない）。
 */
class MeetingPackController extends Controller
{
    /** 一覧（検索・状態の絞り込み・ページ移動）。管理者かどうかは IndexRequest で確認する */
    public function index(IndexRequest $request, IndexAction $action): View
    {
        $keyword = $request->validated('keyword');
        $status = $request->validated('status');

        return view('meeting-pack.management.index', [
            'plans' => $action(keyword: $keyword, status: $status),
            // 画面の検索欄に、今の検索条件を表示し直すための値（未入力は空文字）
            'keyword' => $keyword ?? '',
            'status' => $status ?? '',
        ]);
    }

    /** 新規作成の画面。入力がないため FormRequest は使わず、ここで管理者かどうかを確認する */
    public function create(): View
    {
        $this->authorize('create', MeetingPack::class);

        return view('meeting-pack.management.create');
    }

    /** 新規作成の保存。管理者かどうかと入力の確認は StoreRequest で行い、作成後はそのパックの詳細へ移動する */
    public function store(StoreRequest $request, StoreAction $action): RedirectResponse
    {
        $plan = $action($request->user(), $request->validated());

        return redirect()
            ->route('admin.meeting-packs.show', $plan)
            ->with('success', '面談パックを作成しました。');
    }

    /** 詳細。入力がないため FormRequest は使わず、ここで管理者かどうかを確認する */
    public function show(MeetingPack $plan, ShowAction $action): View
    {
        $this->authorize('view', $plan);

        return view('meeting-pack.management.show', [
            'plan' => $action($plan),
        ]);
    }

    /** 編集の画面。入力がないため FormRequest は使わず、ここで管理者かどうかを確認する */
    public function edit(MeetingPack $plan): View
    {
        $this->authorize('update', $plan);

        return view('meeting-pack.management.edit', [
            'plan' => $plan,
        ]);
    }

    /**
     * 編集の保存。管理者かどうかと入力の確認は UpdateRequest で行う。
     * - 下書き・アーカイブのパック：そのパックの詳細へ移動する
     * - 公開中のパック：新しく作ったパックの詳細へ移動し、変更前のパックをアーカイブしたことも伝える
     * - 公開中のパックを何も変えずに保存したとき：そのパックの詳細へ戻り、更新していないことを info で伝える
     */
    public function update(UpdateRequest $request, MeetingPack $plan, UpdateAction $action): RedirectResponse
    {
        $result = $action($plan, $request->user(), $request->validated());

        if (! $result->changed) {
            return redirect()
                ->route('admin.meeting-packs.show', $result->plan)
                ->with('info', '変更がなかったため、面談パックは更新していません。');
        }

        $message = $result->replaced
            ? '面談パックを更新しました。変更前の面談パックはアーカイブしました。'
            : '面談パックを更新しました。';

        return redirect()
            ->route('admin.meeting-packs.show', $result->plan)
            ->with('success', $message);
    }

    /** 削除。入力がないため、ここで管理者かどうかを確認する。公開中のときは Action が 409 にする。削除したパックの詳細はもうないため、一覧へ移動する */
    public function destroy(MeetingPack $plan, DestroyAction $action): RedirectResponse
    {
        $this->authorize('delete', $plan);

        $action($plan);

        return redirect()
            ->route('admin.meeting-packs.index')
            ->with('success', '面談パックを削除しました。');
    }

    /** 公開する（下書き → 公開中）。入力がないため、ここで管理者かどうかを確認する。状態が合わないときは Action が 409 にする */
    public function publish(MeetingPack $plan, PublishAction $action): RedirectResponse
    {
        $this->authorize('publish', $plan);

        $action($plan, request()->user());

        return redirect()
            ->route('admin.meeting-packs.show', $plan)
            ->with('success', '面談パックを公開しました。');
    }

    /** アーカイブ（公開中 → アーカイブ）。入力がないため、ここで管理者かどうかを確認する。状態が合わないときは Action が 409 にする */
    public function archive(MeetingPack $plan, ArchiveAction $action): RedirectResponse
    {
        $this->authorize('archive', $plan);

        $action($plan, request()->user());

        return redirect()
            ->route('admin.meeting-packs.show', $plan)
            ->with('success', '面談パックをアーカイブしました。');
    }

    /** 下書きへ戻す（アーカイブ → 下書き）。入力がないため、ここで管理者かどうかを確認する。状態が合わないときは Action が 409 にする */
    public function unarchive(MeetingPack $plan, UnarchiveAction $action): RedirectResponse
    {
        $this->authorize('unarchive', $plan);

        $action($plan, request()->user());

        return redirect()
            ->route('admin.meeting-packs.show', $plan)
            ->with('success', '面談パックを下書きに戻しました。');
    }
}
