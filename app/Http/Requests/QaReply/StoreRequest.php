<?php

declare(strict_types=1);

namespace App\Http\Requests\QaReply;

use App\Models\QaReply;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 質問掲示板の回答の投稿の入力を確認する。
 * 回答できるのは、そのスレッドを見られる受講生・コーチ(QaReplyPolicy::create)。解決済のスレッドにも回答できる。
 */
class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        // 「このスレッドに回答できるか」を判断するため、URL の {thread} のスレッドを Policy に一緒に渡す
        return $this->user()?->can('create', [QaReply::class, $this->route('thread')]) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // 画面の maxlength はブラウザ側で簡単に外せるため、サーバー側でも同じ上限を確認する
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
