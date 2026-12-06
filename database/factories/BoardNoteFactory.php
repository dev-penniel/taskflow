<?php

namespace Database\Factories;

use App\Models\Board;
use App\Models\BoardNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BoardNote>
 */
class BoardNoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'board_id' => Board::factory(),
            'user_id' => User::factory(),
            'title' => fake()->optional()->sentence(3),
            'body' => fake()->paragraph(),
            'color' => fake()->randomElement(BoardNote::availableColors()),
        ];
    }
}
