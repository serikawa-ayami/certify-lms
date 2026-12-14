<?php

declare(strict_types=1);

namespace App\Http\Requests\MeetingPack;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 面談パックの編集フォーム（PATCH /admin/meeting-packs/{plan}）の入力を確認する。
 * 入力のルールと項目名は新規作成（StoreRequest）と同じ。認可だけ「編集」で確認する。
 * 状態（status）はこのフォームでは変えないため、ルールに入れない（送られてきても受け付けない）。
 */
class UpdateRequest extends FormRequest
{
    /** 編集できるのは管理者だけ（MeetingPackPolicy::update）。編集するパックは URL の {plan} から取り出す */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('plan')) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'meeting_count' => ['required', 'integer', 'min:1', 'max:100'],
            'price' => ['required', 'integer', 'min:0', 'max:1000000'],
            'stripe_price_id' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }

    /**
     * エラーメッセージの項目名を、画面のラベルに合わせて日本語にする（例：「SKU 名 を入力してください。」）
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'SKU 名',
            'description' => '説明',
            'meeting_count' => '面談回数',
            'price' => '価格',
            'stripe_price_id' => 'Stripe Price ID',
            'sort_order' => '並び順',
        ];
    }
}
