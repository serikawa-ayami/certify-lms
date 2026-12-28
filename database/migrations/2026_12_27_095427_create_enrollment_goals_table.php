<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 個人学習目標テーブル。
 *
 * 受講生が受講登録(資格)ごとに立てる目標。削除は物理削除のみ(論理削除なし)。
 * 達成 / 未達成は achieved_at だけで表す(値がある = 達成済み、null = 未達成)。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_goals', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // 受講登録の行が物理削除されたら、目標も一緒に削除する(親のない目標を残さないため)
            $table->foreignUlid('enrollment_id')
                ->constrained('enrollments')
                ->cascadeOnDelete();
            $table->string('title', 100);
            $table->text('description')->nullable();
            $table->date('target_date')->nullable();
            $table->timestamp('achieved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_goals');
    }
};
