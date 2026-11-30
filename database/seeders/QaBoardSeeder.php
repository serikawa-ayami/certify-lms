<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CertificationStatus;
use App\Enums\QaThreadStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * 開発用 質問掲示板シーダー。画面の確認用に、スレッドと回答の初期データを入れる。
 *
 * 1. 公開中の資格ごとにスレッドを 8 件ずつ作る(公開中の資格 5 件 × 8 件 = 40 件)。
 *    投稿者は受講中の受講生、投稿日時は過去 30 日の中でばらつかせる。約半分を解決済にする。
 *    固定の受講生のスレッド 3 件(下の 3.)は、最初の資格の 8 件に含める。
 * 2. 各スレッドに回答を 0〜3 件付ける。回答者は、受講中の受講生と、その資格の担当コーチ
 *    (QaReplyPolicy で回答できる人だけにして、実際には起こらないデータを作らないため)。
 * 3. 固定の受講生(student@certify-lms.test)のスレッドを 3 件作る。ボタンの出し分けを確認するため。
 *    「自分の質問」がこの 3 件だけになるよう、ランダムな投稿者には固定の受講生を選ばない。
 *    - 未解決・回答あり: 「解決済にする」「編集」が出て、「削除」は出ない(回答があるため)
 *    - 未解決・回答なし: 「解決済にする」「編集」「削除」がすべて出る
 *    - 解決済: 「未解決に戻す」が出る
 *
 * 依存順序: UserSeeder → CertificationSeeder(担当コーチの割当を含む)→ 本 Seeder。
 */
final class QaBoardSeeder extends Seeder
{
    private const THREADS_PER_CERTIFICATION = 8;

    private const TITLES = [
        '過去問の解説で、なぜこの選択肢が正解になるのか分かりません',
        '用語の違いがよく分かりません',
        '計算問題の途中式が合いません',
        'おすすめの勉強の順番はありますか？',
        '模試の見直しのしかたについて',
        '教材の章末問題で迷ったところがあります',
        '暗記のコツを教えてください',
        '試験前 1 週間の過ごし方について',
    ];

    private const BODIES = [
        '教材を読み直しましたが、自分の考え方のどこが間違っているのか分かりません。考え方のヒントをいただけると助かります。',
        '似ている 2 つの用語の違いが整理できていません。具体例があると理解しやすいです。',
        '解説どおりに計算しているつもりですが、答えが合いません。途中でよくある間違いがあれば教えてください。',
        '今は教材を最初から順番に進めていますが、効率のよい進め方があれば知りたいです。',
    ];

    private const REPLY_BODIES = [
        'まずは問題文の条件を 1 つずつ書き出してみると、どこで考え方がずれているか見つけやすいです。',
        '私も同じところでつまずきました。教材の該当の章をもう一度読むと、図の説明が分かりやすかったです。',
        'よくある間違いは、単位をそろえずに計算してしまうことです。途中式を見直してみてください。',
        '過去問を 1 回解いてから教材に戻ると、どこが大事か分かりやすくなります。',
    ];

    public function run(): void
    {
        $students = User::query()
            ->where('role', UserRole::Student->value)
            ->where('status', UserStatus::InProgress->value)
            ->get();
        $certifications = Certification::query()
            ->where('status', CertificationStatus::Published->value)
            ->with('coaches')
            ->get();

        if ($students->isEmpty() || $certifications->isEmpty()) {
            $this->command?->warn('QaBoardSeeder: 受講中の受講生または公開中の資格がありません。先に UserSeeder / CertificationSeeder を実行してください。');

            return;
        }

        $fixedStudent = $students->firstWhere('email', 'student@certify-lms.test');
        $randomAuthors = $students->reject(fn (User $student) => $student->is($fixedStudent));
        $fixedCertification = $certifications->first();

        foreach ($certifications as $certification) {
            // 固定の受講生の 3 件を入れる資格は、そのぶんランダムなスレッドを減らして 8 件にそろえる
            $randomCount = $fixedStudent !== null && $certification->is($fixedCertification)
                ? self::THREADS_PER_CERTIFICATION - 3
                : self::THREADS_PER_CERTIFICATION;

            for ($i = 0; $i < $randomCount; $i++) {
                $thread = $this->createThread(
                    author: $randomAuthors->random(),
                    certification: $certification,
                    createdAt: now()->subDays(random_int(1, 30))->subMinutes(random_int(0, 1439)),
                    // 約半分を解決済にする
                    resolved: $i % 2 === 1,
                );
                $this->createReplies($thread, $certification, $students, random_int(0, 3));
            }
        }

        if ($fixedStudent !== null) {
            $this->seedFixedStudentThreads($fixedStudent, $fixedCertification, $students);
        }
    }

    /**
     * 固定の受講生(student@certify-lms.test)のスレッドを 3 件作る。
     *
     * @param Collection<int, User> $students
     */
    private function seedFixedStudentThreads(User $student, Certification $certification, Collection $students): void
    {
        // ① 未解決・回答あり(回答があるので、投稿者本人でも削除ボタンは出ない)
        $withReplies = $this->createThread($student, $certification, now()->subDays(3), resolved: false, title: '【固定】未解決・回答あり の質問');
        $this->createReplies($withReplies, $certification, $students, 2);

        // ② 未解決・回答なし(投稿者本人は削除できる)
        $this->createThread($student, $certification, now()->subDays(2), resolved: false, title: '【固定】未解決・回答なし の質問');

        // ③ 解決済(「未解決に戻す」ボタンを確認できる)
        $resolved = $this->createThread($student, $certification, now()->subDays(5), resolved: true, title: '【固定】解決済 の質問');
        $this->createReplies($resolved, $certification, $students, 1);
    }

    private function createThread(
        User $author,
        Certification $certification,
        Carbon $createdAt,
        bool $resolved,
        ?string $title = null,
    ): QaThread {
        $thread = QaThread::create([
            'user_id' => $author->id,
            'certification_id' => $certification->id,
            'title' => $title ?? $certification->name.'：'.self::TITLES[array_rand(self::TITLES)],
            'body' => self::BODIES[array_rand(self::BODIES)],
            'status' => $resolved ? QaThreadStatus::Resolved : QaThreadStatus::Open,
            // 解決した日時は、投稿日時より後にする(投稿より前に解決していることはないため)
            'resolved_at' => $resolved ? $this->laterThan($createdAt) : null,
        ]);

        // created_at / updated_at は Eloquent が保存時に「今」を入れるため、forceFill で過去の日時に上書きする
        $thread->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

        return $thread;
    }

    /**
     * スレッドに回答を付ける。回答者は、受講中の受講生と、その資格の担当コーチから選ぶ。
     *
     * @param Collection<int, User> $students
     */
    private function createReplies(QaThread $thread, Certification $certification, Collection $students, int $count): void
    {
        $repliers = $students->merge($certification->coaches);

        for ($i = 0; $i < $count; $i++) {
            $reply = QaReply::create([
                'qa_thread_id' => $thread->id,
                'user_id' => $repliers->random()->id,
                'body' => self::REPLY_BODIES[array_rand(self::REPLY_BODIES)],
            ]);

            // 回答の投稿日時は、スレッドの投稿日時より後にする(質問より前に回答はできないため)
            $repliedAt = $this->laterThan($thread->created_at);
            $reply->forceFill(['created_at' => $repliedAt, 'updated_at' => $repliedAt])->save();
        }
    }

    /**
     * 基準の日時より後で、今より前の日時を返す。
     */
    private function laterThan(Carbon $base): Carbon
    {
        $maxMinutes = max(1, (int) $base->diffInMinutes(now()));

        return $base->copy()->addMinutes(random_int(1, $maxMinutes));
    }
}
