<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Plan\IndexRequest;
use App\Models\Plan;
use App\UseCases\Plan\IndexAction;
use App\UseCases\Plan\ShowAction;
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

    /** 詳細。入力がないため FormRequest は使わず、ここで管理者かどうかを確認する */
    public function show(Plan $plan, ShowAction $action): View
    {
        $this->authorize('view', $plan);

        return view('plan.management.show', [
            'plan' => $action($plan),
        ]);
    }
}
