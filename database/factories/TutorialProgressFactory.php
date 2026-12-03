<?php

namespace Database\Factories;

use App\Models\Tutorial;
use App\Models\TutorialProgress;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TutorialProgress>
 */
class TutorialProgressFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'tutorial_id' => Tutorial::factory(),
            'current_step' => 0,
            'started_at' => now(),
            'completed_at' => null,
            'dismissed_at' => null,
            'last_seen_at' => now(),
        ];
    }

    /**
     * Indicate that the tutorial has been completed.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'completed_at' => now(),
            'last_seen_at' => now(),
        ]);
    }

    /**
     * Indicate that the tutorial was dismissed.
     */
    public function dismissed(): static
    {
        return $this->state(fn (array $attributes) => [
            'dismissed_at' => now(),
        ]);
    }
}
