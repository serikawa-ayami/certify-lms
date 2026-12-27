<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\EnrollmentGoal\StoreRequest;
use App\Models\Enrollment;
use App\UseCases\EnrollmentGoal\StoreAction;
use Illuminate\Http\RedirectResponse;

/**
 * 個人学習目標の Controller(受講生本人のみ)。
 * 目標の一覧と追加フォームは受講登録詳細(enrollments.show)の中にあるため、操作後はすべてそこへ戻す。
 */
class EnrollmentGoalController extends Controller
{
    public function store(StoreRequest $request, Enrollment $enrollment, StoreAction $action): RedirectResponse
    {
        $action($enrollment, $request->validated());

        return redirect()
            ->route('enrollments.show', $enrollment)
            ->with('success', '目標を追加しました。');
    }
}
