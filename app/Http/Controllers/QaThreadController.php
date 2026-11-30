<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Http\Requests\QaThread\IndexRequest;
use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;
use App\UseCases\QaThread\IndexAction;
use App\UseCases\QaThread\ShowAction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\View;

/**
 * 質問掲示板のスレッドの Controller。
 * 受講生・コーチ(公開側 /qa-board)と管理者(管理者画面 /admin/qa-board)で共通で使う。
 * 画面の出し分けは Blade 側でルート名(admin.*)を見て行う。
 */
class QaThreadController extends Controller
{
    public function index(IndexRequest $request, IndexAction $action): View
    {
        $viewer = $request->user();
        $filters = $request->filters();

        $threads = $action(
            viewer: $viewer,
            keyword: $filters['keyword'],
            status: $filters['status'],
            certificationId: $filters['certification_id'],
        );

        return view('qa-thread.index', [
            'threads' => $threads,
            'filters' => $filters,
            'certifications' => $this->certificationOptions($viewer),
            'publishedStatus' => CertificationStatus::Published,
        ]);
    }

    public function show(QaThread $thread, ShowAction $action): View
    {
        // 担当外・公開停止中の資格のスレッドは、URL を直接開いても 403 にする
        $this->authorize('view', $thread);

        return view('qa-thread.show', [
            'thread' => $action($thread),
        ]);
    }

    /**
     * 一覧の「資格チップ」に並べる資格。見られるスレッドの範囲と合わせる。
     *
     * - 管理者: 全資格(公開停止中の資格には、画面で「(アーカイブ)」などのラベルが付く)
     * - コーチ: 担当している資格のうち、公開中の資格
     * - 受講生: 公開中の資格
     *
     * @return Collection<int, Certification>
     */
    private function certificationOptions(User $viewer): Collection
    {
        $query = Certification::query()->orderBy('name');

        return match ($viewer->role) {
            UserRole::Admin => $query->get(),
            UserRole::Coach => $query->published()->assignedTo($viewer)->get(),
            default => $query->published()->get(),
        };
    }
}
