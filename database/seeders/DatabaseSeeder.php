<?php

namespace Database\Seeders;

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $admin = User::updateOrCreate(
            ['email' => 'admin@taskflow.test'],
            [
                'name' => 'Alex Morgan',
                'password' => 'password',
                'role' => 'admin',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $member = User::updateOrCreate(
            ['email' => 'user@taskflow.test'],
            [
                'name' => 'Jordan Lee',
                'password' => 'password',
                'role' => 'user',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $website = Project::firstOrCreate(
            ['name' => 'Website Redesign'],
            [
                'description' => 'Refresh the marketing website with a new design system and clearer messaging.',
                'owner_id' => $admin->id,
                'start_date' => now()->subWeeks(2)->toDateString(),
                'due_date' => now()->addWeeks(4)->toDateString(),
                'status' => ProjectStatus::Active,
            ],
        );

        $onboarding = Project::firstOrCreate(
            ['name' => 'Client Onboarding'],
            [
                'description' => 'Standardize the onboarding process for new client accounts.',
                'owner_id' => $member->id,
                'start_date' => now()->subWeek()->toDateString(),
                'due_date' => now()->addWeeks(2)->toDateString(),
                'status' => ProjectStatus::Planning,
            ],
        );

        $tasks = [
            [
                'title' => 'Draft the new homepage copy',
                'description' => 'Write the hero section, feature highlights and call to action.',
                'project_id' => $website->id,
                'assigned_user_id' => $member->id,
                'status' => TaskStatus::InProgress,
                'due_date' => now()->addDays(3)->toDateString(),
            ],
            [
                'title' => 'Review brand colour palette',
                'description' => 'Confirm accessible colour combinations for the refreshed design.',
                'project_id' => $website->id,
                'assigned_user_id' => $admin->id,
                'status' => TaskStatus::Pending,
                'due_date' => now()->addDays(7)->toDateString(),
            ],
            [
                'title' => 'Publish accessibility checklist',
                'description' => null,
                'project_id' => $website->id,
                'assigned_user_id' => $member->id,
                'status' => TaskStatus::Completed,
                'due_date' => now()->subDays(2)->toDateString(),
                'completed_at' => now()->subDays(2),
            ],
            [
                'title' => 'Collect onboarding feedback',
                'description' => 'Interview two recent clients about their onboarding experience.',
                'project_id' => $onboarding->id,
                'assigned_user_id' => $member->id,
                'status' => TaskStatus::Pending,
                'due_date' => now()->subDays(4)->toDateString(),
            ],
            [
                'title' => 'Build the onboarding checklist template',
                'description' => 'Create a reusable checklist for account managers.',
                'project_id' => $onboarding->id,
                'assigned_user_id' => $admin->id,
                'status' => TaskStatus::Blocked,
                'due_date' => now()->addDays(10)->toDateString(),
            ],
            [
                'title' => 'Schedule kick-off meeting',
                'description' => 'Book a kick-off call with the client success team.',
                'project_id' => $onboarding->id,
                'assigned_user_id' => $member->id,
                'status' => TaskStatus::Completed,
                'due_date' => now()->addDays(1)->toDateString(),
                'completed_at' => now(),
            ],
        ];

        foreach ($tasks as $task) {
            Task::firstOrCreate(
                ['title' => $task['title']],
                [
                    ...$task,
                    'completed_at' => $task['completed_at'] ?? null,
                ],
            );
        }
    }
}
