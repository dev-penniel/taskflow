<?php

namespace Database\Factories;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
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
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'project_id' => Project::factory(),
            'board_id' => null,
            'board_column_id' => null,
            'assigned_user_id' => User::factory(),
            'status' => TaskStatus::Pending,
            'priority' => TaskPriority::Medium,
            'start_date' => null,
            'due_date' => now()->addWeek()->toDateString(),
            'completed_at' => null,
        ];
    }

    /**
     * Configure the model factory.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Task $task): void {
            if ($task->assigned_user_id !== null) {
                $task->assignees()->syncWithoutDetaching([$task->assigned_user_id]);
            }

            if ($task->board_id !== null) {
                return;
            }

            $board = $task->project->boards()->orderBy('id')->first();

            if ($board === null) {
                return;
            }

            $column = $board->columns()
                ->where('maps_to', $task->status->value)
                ->orderBy('position')
                ->first();

            $task->forceFill([
                'board_id' => $board->id,
                'board_column_id' => $column?->id,
            ])->save();
        });
    }

    /**
     * Indicate that the task is in progress.
     */
    public function inProgress(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TaskStatus::InProgress,
        ]);
    }

    /**
     * Indicate that the task is completed.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TaskStatus::Completed,
            'completed_at' => now(),
        ]);
    }

    /**
     * Indicate that the task is blocked.
     */
    public function blocked(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TaskStatus::Blocked,
        ]);
    }

    /**
     * Indicate that the task is overdue.
     */
    public function overdue(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TaskStatus::Pending,
            'due_date' => now()->subWeek()->toDateString(),
        ]);
    }

    /**
     * Indicate the task's priority.
     */
    public function priority(TaskPriority $priority): static
    {
        return $this->state(fn (array $attributes) => [
            'priority' => $priority,
        ]);
    }
}
