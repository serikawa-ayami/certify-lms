<?php

declare(strict_types=1);

namespace App\Http\Requests\QaThread;

use App\Enums\CertificationStatus;
use App\Models\QaThread;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 質問掲示板のスレッド投稿の入力を確認する。投稿できるのは受講生のみ(QaThreadPolicy::create)。
 */
class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', QaThread::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // 資格は必須。資格のテーブルには下書き・アーカイブの資格もあるため、
            // 「公開中の資格」に絞って存在を確認する(受講登録していない資格でも質問できる)
            'certification_id' => [
                'required',
                'string',
                Rule::exists('certifications', 'id')
                    ->where('status', CertificationStatus::Published->value),
            ],
            // 画面の maxlength はブラウザ側で簡単に外せるため、サーバー側でも同じ上限を確認する
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'certification_id' => '資格',
            'title' => 'タイトル',
            'body' => '本文',
        ];
    }

    /**
     * 資格は選択式のため、標準の「資格 を入力してください。」では不自然になる。この 1 つだけ個別のメッセージにする。
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'certification_id.required' => '資格を選択してください。',
        ];
    }
}
