<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\EnrollmentGoalFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 個人学習目標。受講生が受講登録(資格)ごとに「いつまでに何を達成したいか」を記録する。
 *
 * 達成 / 未達成は achieved_at だけで表す(値がある = 達成済み、null = 未達成)。
 * 削除は物理削除のみ。
 *
 * 関連: Enrollment(受講登録)
 */
class EnrollmentGoal extends Model
{
    /** @use HasFactory<EnrollmentGoalFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'enrollment_id',
        'title',
        'description',
        'target_date',
        'achieved_at',
    ];

    protected $casts = [
        'target_date' => 'date',
        'achieved_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Enrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /**
     * 達成済みかどうか。達成日時が入っていれば達成済み。
     */
    public function isAchieved(): bool
    {
        return $this->achieved_at !== null;
    }

    /**
     * 目標を表示する順番に並べる(受講登録詳細・ダッシュボード共通)。
     *
     * 1. 未達成が先、達成済みが後
     * 2. 目標期日が近い順(期日なしは最後)
     * 3. ここまで同じなら、新しく作った順
     *
     * 2 と 3 は、達成済みの目標同士にも同じように使う。
     */
    public function scopeDisplayOrder(Builder $query): Builder
    {
        return $query
            // 未達成(null)を 0、達成済みを 1 にして、未達成を先に並べる
            ->orderByRaw('CASE WHEN achieved_at IS NULL THEN 0 ELSE 1 END')
            // MySQL は null を先頭に並べるため、期日なしを 1 にして後ろに回す
            ->orderByRaw('CASE WHEN target_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('target_date')
            ->orderByDesc('created_at');
    }
}
