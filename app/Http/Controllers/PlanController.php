<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Plan\IndexRequest;
use App\Http\Requests\Plan\StoreRequest;
use App\Http\Requests\Plan\UpdateRequest;
use App\Models\Plan;
use App\UseCases\Plan\ArchiveAction;
use App\UseCases\Plan\DestroyAction;
use App\UseCases\Plan\IndexAction;
use App\UseCases\Plan\PublishAction;
use App\UseCases\Plan\ShowAction;
use App\UseCases\Plan\StoreAction;
use App\UseCases\Plan\UnarchiveAction;
use App\UseCases\Plan\UpdateAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * 管理者用のプラン管理画面の Controller。
 * ルートの {plan} と、メソッドの引数 Plan $plan の名前を合わせて、URL の id からプランを探す（ルートモデルバインディング）。
 */
class PlanController extends Controller
{
    /** 一覧（検索・状態の絞り込み・ページ移動）。管理者かどうかは IndexRequest で確認する */
    public function index(IndexRequest $request, IndexAction $action): View
    {
        $keyword = $request->validated('keyword');
        $status = $request->validated('status');

        return view('plan.management.index', [
            'plans' => $action(keyword: $keyword, status: $status),
            // 画面の検索欄に、今の検索条件を表示し直すための値（未入力は空文字）
            'keyword' => $keyword ?? '',
            'status' => $status ?? '',
        ]);
    }

    /** 新規作成の画面。入力がないため FormRequest は使わず、ここで管理者かどうかを確認する */
    public function create(): View
    {
        $this->authorize('create', Plan::class);

        return view('plan.management.create');
    }

    /** 新規作成の保存。管理者かどうかと入力の確認は StoreRequest で行い、作成後はそのプランの詳細へ移動する */
    public function store(StoreRequest $request, StoreAction $action): RedirectResponse
    {
        $plan = $action($request->user(), $request->validated());

        return redirect()
            ->route('admin.plans.show', $plan)
            ->with('success', 'プランを作成しました。');
    }

    /** 詳細。入力がないため FormRequest は使わず、ここで管理者かどうかを確認する */
    public function show(Plan $plan, ShowAction $action): View
    {
        $this->authorize('view', $plan);

        return view('plan.management.show', [
            'plan' => $action($plan),
        ]);
    }

    /** 編集の画面。入力がないため FormRequest は使わず、ここで管理者かどうかを確認する */
    public function edit(Plan $plan): View
    {
        $this->authorize('update', $plan);

        return view('plan.management.edit', [
            'plan' => $plan,
        ]);
    }

    /**
     * 編集の保存（PUT）。管理者かどうかと入力の確認は UpdateRequest で行う。
     * - 下書き・アーカイブのプラン：そのプランの詳細へ移動する
     * - 公開中のプラン：新しく作ったプランの詳細へ移動し、変更前のプランをアーカイブしたことも伝える
     * - 公開中のプランを何も変えずに保存したとき：そのプランの詳細へ戻り、更新していないことを info で伝える
     */
    public function update(UpdateRequest $request, Plan $plan, UpdateAction $action): RedirectResponse
    {
        $result = $action($plan, $request->user(), $request->validated());

        if (! $result->changed) {
            return redirect()
                ->route('admin.plans.show', $result->plan)
                ->with('info', '変更がなかったため、プランは更新していません。');
        }

        $message = $result->replaced
            ? 'プランを更新しました。変更前のプランはアーカイブしました。'
            : 'プランを更新しました。';

        return redirect()
            ->route('admin.plans.show', $result->plan)
            ->with('success', $message);
    }

    /** 削除。入力がないため、ここで管理者かどうかを確認する。削除できないプランのときは Action が 409 にする。削除したプランの詳細はもうないため、一覧へ移動する */
    public function destroy(Plan $plan, DestroyAction $action): RedirectResponse
    {
        $this->authorize('delete', $plan);

        $action($plan);

        return redirect()
            ->route('admin.plans.index')
            ->with('success', 'プランを削除しました。');
    }

    /** 公開する（下書き → 公開中）。入力がないため、ここで管理者かどうかを確認する。状態が合わないときは Action が 409 にする */
    public function publish(Plan $plan, PublishAction $action): RedirectResponse
    {
        $this->authorize('publish', $plan);

        $action($plan, request()->user());

        return redirect()
            ->route('admin.plans.show', $plan)
            ->with('success', 'プランを公開しました。');
    }

    /** アーカイブ（公開中 → アーカイブ）。入力がないため、ここで管理者かどうかを確認する。状態が合わないときは Action が 409 にする */
    public function archive(Plan $plan, ArchiveAction $action): RedirectResponse
    {
        $this->authorize('archive', $plan);

        $action($plan, request()->user());

        return redirect()
            ->route('admin.plans.show', $plan)
            ->with('success', 'プランをアーカイブしました。');
    }

    /** 下書きへ戻す（アーカイブ → 下書き）。入力がないため、ここで管理者かどうかを確認する。状態が合わないときは Action が 409 にする */
    public function unarchive(Plan $plan, UnarchiveAction $action): RedirectResponse
    {
        $this->authorize('unarchive', $plan);

        $action($plan, request()->user());

        return redirect()
            ->route('admin.plans.show', $plan)
            ->with('success', 'プランを下書きに戻しました。');
    }
}
