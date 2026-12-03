<?php

namespace Database\Factories;

use App\Enums\TaskStatus;
use App\Models\Board;
use App\Models\BoardColumn;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BoardColumn>
 */
class BoardColumnFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'board_id' => Board::factory(),
            'name' => Str::title($name),
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('##'),
            'position' => fake()->numberBetween(0, 5),
            'color' => fake()->randomElement(['zinc', 'blue', 'amber', 'green', 'purple']),
            'maps_to' => TaskStatus::Pending,
            'is_completed' => false,
        ];
    }

    /**
     * Indicate that the column represents completed work.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'maps_to' => TaskStatus::Completed,
            'is_completed' => true,
        ]);
    }
}
