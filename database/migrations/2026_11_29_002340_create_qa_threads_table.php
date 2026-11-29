<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 質問掲示板のスレッド(質問)テーブル。
 *
 * 受講生が資格を選んで投稿する公開 Q&A。削除は物理削除のみ(論理削除なし)。
 * 回答数はカラムを持たず、取得時に withCount('replies') で数える。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qa_threads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignUlid('certification_id')
                ->constrained('certifications')
                ->restrictOnDelete();
            $table->string('title', 200);
            $table->text('body');
            $table->string('status', 20)->default('unresolved');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            // 一覧の絞り込みとコーチダッシュボードの未回答集計(資格 × 状態)用
            $table->index(['certification_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_threads');
    }
};
