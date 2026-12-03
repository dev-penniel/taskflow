<?php

namespace Database\Factories;

use App\Models\Tutorial;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tutorial>
 */
class TutorialFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = Str::title(fake()->unique()->words(3, true));

        return [
            'title' => $title,
            'slug' => Str::slug($title).'-'.fake()->unique()->numberBetween(100, 999),
            'description' => fake()->sentence(),
            'icon' => 'sparkles',
            'audiences' => null,
            'is_active' => true,
            'auto_introduce' => false,
            'position' => fake()->numberBetween(0, 20),
            'estimated_minutes' => fake()->numberBetween(2, 10),
        ];
    }

    /**
     * Indicate that the tutorial opens automatically for first-time users.
     */
    public function autoIntroduce(): static
    {
        return $this->state(fn (array $attributes) => [
            'auto_introduce' => true,
        ]);
    }

    /**
     * Indicate that the tutorial is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
