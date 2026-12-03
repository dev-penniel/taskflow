<?php

namespace Database\Factories;

use App\Enums\BusinessRole;
use App\Enums\MemberRole;
use App\Enums\ProjectStatus;
use App\Models\Business;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name' => fake()->sentence(3),
            'description' => fake()->paragraph(),
            'owner_id' => User::factory(),
            'start_date' => now()->toDateString(),
            'due_date' => now()->addMonth()->toDateString(),
            'status' => ProjectStatus::Planning,
            'archived_at' => null,
            'completed_at' => null,
        ];
    }

    /**
     * Configure the model factory.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Project $project): void {
            if ($project->business === null) {
                return;
            }

            $project->business->members()->syncWithoutDetaching([
                $project->owner_id => [
                    'role' => BusinessRole::ProjectManager->value,
                    'is_active' => true,
                ],
            ]);

            $project->members()->syncWithoutDetaching([
                $project->owner_id => ['role' => MemberRole::Manager->value],
            ]);
        });
    }

    /**
     * Indicate that the project is active.
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ProjectStatus::Active,
        ]);
    }

    /**
     * Indicate that the project is completed.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ProjectStatus::Completed,
            'completed_at' => now(),
        ]);
    }

    /**
     * Indicate that the project is on hold.
     */
    public function onHold(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ProjectStatus::OnHold,
        ]);
    }

    /**
     * Indicate that the project is archived.
     */
    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'archived_at' => now(),
        ]);
    }
}
