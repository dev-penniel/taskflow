<?php

namespace Database\Factories;

use App\Enums\BoardStatus;
use App\Models\Board;
use App\Models\Business;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Board>
 */
class BoardFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => null,
            'project_id' => Project::factory(),
            'name' => fake()->sentence(2),
            'description' => fake()->paragraph(),
            'status' => BoardStatus::Active,
            'due_date' => now()->addMonth()->toDateString(),
            'completed_at' => null,
            'created_by' => null,
        ];
    }

    /**
     * Configure the model factory.
     */
    public function configure(): static
    {
        return $this
            ->afterMaking(function (Board $board): void {
                if ($board->business_id !== null || $board->project_id === null) {
                    return;
                }

                $board->business_id = Project::query()
                    ->whereKey($board->project_id)
                    ->value('business_id')
                    ?? Business::factory()->create()->id;
            })
            ->afterCreating(function (Board $board): void {
                if ($board->columns()->exists()) {
                    return;
                }

                $board->createDefaultColumns();
            });
    }

    /**
     * Indicate that the board is completed.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => BoardStatus::Completed,
            'completed_at' => now(),
        ]);
    }

    /**
     * Indicate that the board is archived.
     */
    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => BoardStatus::Archived,
        ]);
    }

    /**
     * Indicate that the board is overdue.
     */
    public function overdue(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => BoardStatus::Active,
            'due_date' => now()->subWeek()->toDateString(),
        ]);
    }
}
