<?php

declare(strict_types=1);

namespace App\Http\Requests\QaReply;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 質問掲示板の回答の編集の入力を確認する。編集できるのは回答した本人のみ(QaReplyPolicy::update)。
 */
class UpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('reply')) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * 回答の本文は、スレッドの本文と区別できるよう、項目名を「回答」にする。
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'body' => '回答',
        ];
    }
}
