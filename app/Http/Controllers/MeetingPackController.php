<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MeetingPack\IndexRequest;
use App\Http\Requests\MeetingPack\StoreRequest;
use App\Http\Requests\MeetingPack\UpdateRequest;
use App\Models\MeetingPack;
use App\UseCases\MeetingPack\IndexAction;
use App\UseCases\MeetingPack\ShowAction;
use App\UseCases\MeetingPack\StoreAction;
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

    /** 編集の保存。管理者かどうかと入力の確認は UpdateRequest で行い、保存後はそのパックの詳細へ移動する */
    public function update(UpdateRequest $request, MeetingPack $plan, UpdateAction $action): RedirectResponse
    {
        $action($plan, $request->user(), $request->validated());

        return redirect()
            ->route('admin.meeting-packs.show', $plan)
            ->with('success', '面談パックを更新しました。');
    }
}
