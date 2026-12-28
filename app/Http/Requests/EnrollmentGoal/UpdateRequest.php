<?php

declare(strict_types=1);

namespace App\Http\Requests\EnrollmentGoal;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 個人学習目標の編集の入力を確認する。編集できるのは受講生本人のみ(EnrollmentGoalPolicy::update)。
 * 入力のルールは追加(StoreRequest)と同じにする。
 */
class UpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('goal')) ?? false;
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
            // 期日を過ぎた目標のタイトルなども直せるよう、過去の日付も許可する(PM 確認済み)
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
