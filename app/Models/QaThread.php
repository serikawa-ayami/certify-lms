<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QaThreadStatus;
use App\Enums\UserRole;
use Database\Factories\QaThreadFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 質問掲示板のスレッド(質問)。受講生が資格を選んで投稿する。
 *
 * 削除は物理削除のみ。削除するとスレッドの回答も一緒に削除される(qa_replies の cascade)。
 *
 * 関連: User(投稿者) / Certification / QaReply(回答)
 */
class QaThread extends Model
{
    /** @use HasFactory<QaThreadFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'user_id',
        'certification_id',
        'title',
        'body',
        'status',
        'resolved_at',
    ];

    protected $casts = [
        'status' => QaThreadStatus::class,
        'resolved_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Certification, $this>
     */
    public function certification(): BelongsTo
    {
        return $this->belongsTo(Certification::class);
    }

    /**
     * @return HasMany<QaReply, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(QaReply::class);
    }

    /**
     * ログイン中のユーザーが見られるスレッドだけに絞り込む(一覧用)。
     * 1 件ずつ判断する QaThreadPolicy::view と同じルールを、一覧では 1 回のクエリで行う。
     *
     * - 管理者: 全資格のスレッド(公開停止中の資格も含む)
     * - コーチ: 担当している資格のうち、公開中の資格のスレッド
     * - 受講生: 公開中の資格のスレッド(受講登録していない資格も含む)
     */
    public function scopeForUser(Builder $query, User $user): Builder
    {
        return match ($user->role) {
            UserRole::Admin => $query,
            UserRole::Coach => $query->whereHas(
                'certification',
                fn (Builder $q) => $q->published()->assignedTo($user),
            ),
            UserRole::Student => $query->whereHas(
                'certification',
                fn (Builder $q) => $q->published(),
            ),
            default => $query->whereRaw('1 = 0'),
        };
    }
}
