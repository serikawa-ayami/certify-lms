<?php

declare(strict_types=1);

namespace App\UseCases\Enrollment;

use App\Enums\EnrollmentStatus;
use App\Exceptions\Enrollment\EnrollmentInvalidTransitionException;
use App\Models\Enrollment;
use App\Services\DefaultEnrollmentService;
use Illuminate\Support\Facades\DB;

/**
 * 受講生による受講解除(SoftDelete) Action。learning 状態の Enrollment のみ削除可。
 * passed / failed は履歴として残すため拒否する。
 * 個人学習目標(EnrollmentGoal)も一緒に物理削除する(履歴は残さない。PM 確認済み)。
 *
 * 当該 Enrollment が受講生のデフォルト資格だった場合は、他の learning|passed 残存件数で自動振替 / NULL リセット。
 */
final class DestroyAction
{
    public function __construct(
        private readonly DefaultEnrollmentService $defaultEnrollmentService,
    ) {}

    /**
     * @throws EnrollmentInvalidTransitionException
     */
    public function __invoke(Enrollment $enrollment): void
    {
        if ($enrollment->status !== EnrollmentStatus::Learning) {
            throw EnrollmentInvalidTransitionException::forDestroy();
        }

        DB::transaction(function () use ($enrollment) {
            $user = $enrollment->user;

            DB::transaction(function () use ($enrollment) {
                $user = $enrollment->user;

                // 受講登録は論理削除で行が残るため、外部キーの cascadeOnDelete では目標が消えない。ここで明示的に削除する。
                // 途中で失敗したときに目標だけ消えないよう、受講登録の削除と同じトランザクションの中で行う
                $enrollment->goals()->delete();

                $enrollment->delete();

                $this->defaultEnrollmentService->resolveAfterStatusChange($user, $enrollment);
            });

            $enrollment->delete();

            $this->defaultEnrollmentService->resolveAfterStatusChange($user, $enrollment);
        });
    }
}
