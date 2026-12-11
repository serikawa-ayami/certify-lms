<?php

declare(strict_types=1);

namespace App\Http\Requests\Plan;

use App\Models\Plan;
use Illuminate\Foundation\Http\FormRequest;

/**
 * プラン管理の一覧（GET /admin/plans）の検索条件（キーワード / 状態 / ページ）を確認する。
 */
class IndexRequest extends FormRequest
{
    /** 一覧を見られるのは管理者だけ（PlanPolicy::viewAny） */
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Plan::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // キーワードは任意。画面の入力欄（maxlength="100"）と同じ上限をサーバー側でも確認する
            'keyword' => ['nullable', 'string', 'max:100'],
            // 状態は「全ステータス(空) / 下書き / 公開中 / アーカイブ」だけを受け付ける。
            // Rule::enum は日本語のエラーメッセージ（enum）が用意されていないため、in: を使う
            'status' => ['nullable', 'in:draft,published,archived'],
            // ページ番号。URL を書き換えて 0 や文字にされたときはエラーにする
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * エラーメッセージの項目名を日本語にする（例：「キーワード は 100 文字以内で入力してください。」）
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'keyword' => 'キーワード',
            'status' => 'ステータス',
            'page' => 'ページ',
        ];
    }
}
