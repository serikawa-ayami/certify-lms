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
            'keyword' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:draft,published,archived'],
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
