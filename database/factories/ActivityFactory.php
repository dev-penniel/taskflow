<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_type' => Task::class,
            'subject_id' => Task::factory(),
            'user_id' => User::factory(),
            'action' => 'updated',
            'description' => fake()->sentence(),
            'meta' => null,
        ];
    }
}
