<?php

declare(strict_types=1);

namespace App\Http\Requests\Plan;

use Illuminate\Foundation\Http\FormRequest;

/**
 * プランの編集フォーム（PUT /admin/plans/{plan}）の入力を確認する。
 * 入力のルールと項目名は新規作成（StoreRequest）と同じ。認可だけ「編集」で確認する。
 * 状態（status）はこのフォームでは変えないため、ルールに入れない（送られてきても受け付けない）。
 */
class UpdateRequest extends FormRequest
{
    /** 編集できるのは管理者だけ（PlanPolicy::update）。編集するプランは URL の {plan} から取り出す */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('plan')) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'default_meeting_quota' => ['required', 'integer', 'min:0', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }

    /**
     * エラーメッセージの項目名を、画面のラベルに合わせて日本語にする（例：「プラン名 を入力してください。」）
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'プラン名',
            'description' => '説明',
            'duration_days' => '受講期間',
            'default_meeting_quota' => '初期付与面談回数',
            'sort_order' => '並び順',
        ];
    }
}
