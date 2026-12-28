<?php

declare(strict_types=1);

namespace App\Http\Requests\EnrollmentGoal;

use App\Models\EnrollmentGoal;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 個人学習目標の追加の入力を確認する。追加できるのは受講生本人のみ(EnrollmentGoalPolicy::create)。
 */
class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        // 「この受講登録に目標を追加できるか」を判断するため、URL の {enrollment} を Policy に一緒に渡す
        return $this->user()?->can('create', [EnrollmentGoal::class, $this->route('enrollment')]) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // 画面の maxlength はブラウザ側で簡単に外せるため、サーバー側でも同じ上限を確認する
            'title' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            // 期日を過ぎた目標も編集できるよう、過去の日付も許可する(PM 確認済み)
            'target_date' => ['nullable', 'date'],
        ];
    }

    /**
     * エラーメッセージの項目名を、画面のラベルに合わせる。
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => '目標',
            'description' => '詳細',
            'target_date' => '目標期日',
        ];
    }
}
