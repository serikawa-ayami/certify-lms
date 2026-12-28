<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EnrollmentGoal>
 */
class EnrollmentGoalFactory extends Factory
{
    protected $model = EnrollmentGoal::class;

    /**
     * 何も指定しないときは、期日が 30 日後の「未達成」の目標を作る。
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'enrollment_id' => Enrollment::factory(),
            'title' => fake()->realText(40),
            'description' => fake()->realText(100),
            'target_date' => now()->addDays(30)->toDateString(),
            'achieved_at' => null,
        ];
    }

    /**
     * 達成済みの目標にする。
     */
    public function achieved(): static
    {
        return $this->state(fn () => ['achieved_at' => now()]);
    }

    /**
     * 目標期日なしの目標にする。
     */
    public function withoutTargetDate(): static
    {
        return $this->state(fn () => ['target_date' => null]);
    }
}
