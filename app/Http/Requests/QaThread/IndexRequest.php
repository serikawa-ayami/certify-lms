<?php

declare(strict_types=1);

namespace App\Http\Requests\QaThread;

use App\Models\QaThread;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 質問掲示板の一覧の絞り込み条件(キーワード / 解決状態 / 資格)を確認する。
 * 受講生・コーチ(公開側)と管理者(管理者画面)で共通で使う。
 */
class IndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', QaThread::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // キーワードは任意。画面の入力欄(maxlength="100")と同じ上限をサーバー側でも確認する
            'keyword' => ['nullable', 'string', 'max:100'],
            // 解決状態は「すべて(空) / 未解決 / 解決済」の 3 つだけを受け付ける
            'status' => ['nullable', 'in:unresolved,resolved'],
            // 資格はチップをクリックすると URL に付く。URL を書き換えて存在しない ID にされたときはエラーにする
            'certification_id' => ['nullable', 'ulid', 'exists:certifications,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'keyword' => 'キーワード',
            'status' => '解決状態',
            'certification_id' => '資格',
        ];
    }

    /**
     * 画面(_filter.blade.php)に今の絞り込み条件を渡すための値。
     *
     * @return array{keyword: ?string, status: ?string, certification_id: ?string}
     */
    public function filters(): array
    {
        return [
            'keyword' => $this->validated('keyword'),
            'status' => $this->validated('status'),
            'certification_id' => $this->validated('certification_id'),
        ];
    }
}
