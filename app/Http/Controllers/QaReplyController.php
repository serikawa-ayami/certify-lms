<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\QaReply\StoreRequest;
use App\Http\Requests\QaReply\UpdateRequest;
use App\Models\QaReply;
use App\Models\QaThread;
use App\UseCases\QaReply\DestroyAction;
use App\UseCases\QaReply\StoreAction;
use App\UseCases\QaReply\UpdateAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * 質問掲示板の回答の Controller(投稿・編集・削除)。
 * 回答の削除は、公開側(回答した本人)と管理者画面(管理者)の両方のルートから呼ばれる。
 */
class QaReplyController extends Controller
{
    public function store(StoreRequest $request, QaThread $thread, StoreAction $action): RedirectResponse
    {
        $action($thread, $request->user(), $request->validated());

        return redirect()
            ->route('qa-board.show', $thread)
            ->with('success', '回答を投稿しました。');
    }

    public function edit(QaThread $thread, QaReply $reply): View
    {
        $this->ensureReplyBelongsToThread($thread, $reply);
        // 編集画面を開くだけのときも確認する(他人の回答の編集画面は、URL を直接開いても 403 にする)
        $this->authorize('update', $reply);

        return view('qa-thread.reply-edit', [
            'thread' => $thread,
            'reply' => $reply,
        ]);
    }

    public function update(UpdateRequest $request, QaThread $thread, QaReply $reply, UpdateAction $action): RedirectResponse
    {
        $this->ensureReplyBelongsToThread($thread, $reply);

        $action($reply, $request->validated());

        return redirect()
            ->route('qa-board.show', $thread)
            ->with('success', '回答を更新しました。');
    }

    public function destroy(Request $request, QaThread $thread, QaReply $reply, DestroyAction $action): RedirectResponse
    {
        $this->ensureReplyBelongsToThread($thread, $reply);
        $this->authorize('delete', $reply);

        $action($reply);

        // 管理者画面(admin.qa-board.replies.destroy)から呼ばれたときは、管理者のスレッド詳細へ戻す
        $showRoute = $request->routeIs('admin.*') ? 'admin.qa-board.show' : 'qa-board.show';

        return redirect()
            ->route($showRoute, $thread)
            ->with('success', '回答を削除しました。');
    }

    /**
     * URL のスレッドと回答がつながっているかを確認する。
     * 別のスレッドの回答の ID を組み合わせた URL を開かれたときは、そのページは存在しないものとして 404 にする。
     */
    private function ensureReplyBelongsToThread(QaThread $thread, QaReply $reply): void
    {
        if ($reply->qa_thread_id !== $thread->id) {
            throw new NotFoundHttpException;
        }
    }
}
