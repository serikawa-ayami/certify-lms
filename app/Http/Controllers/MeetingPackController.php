<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MeetingPack\IndexRequest;
use App\Models\MeetingPack;
use App\UseCases\MeetingPack\IndexAction;
use App\UseCases\MeetingPack\ShowAction;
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

    /** 詳細。入力がないため FormRequest は使わず、ここで管理者かどうかを確認する */
    public function show(MeetingPack $plan, ShowAction $action): View
    {
        $this->authorize('view', $plan);

        return view('meeting-pack.management.show', [
            'plan' => $action($plan),
        ]);
    }
}
