<?php

namespace Database\Factories;

use App\Models\Tutorial;
use App\Models\TutorialStep;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TutorialStep>
 */
class TutorialStepFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tutorial_id' => Tutorial::factory(),
            'title' => fake()->sentence(4),
            'body' => fake()->paragraph(),
            'target_selector' => null,
            'route_pattern' => 'dashboard',
            'placement' => 'auto',
            'position' => 0,
        ];
    }
}
