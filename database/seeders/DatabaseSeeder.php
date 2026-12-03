<?php

namespace Database\Seeders;

use App\Enums\BoardStatus;
use App\Enums\BusinessRole;
use App\Enums\BusinessStatus;
use App\Enums\MemberRole;
use App\Enums\NotificationCategory;
use App\Enums\ProjectStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Activity;
use App\Models\Board;
use App\Models\Business;
use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskFlowNotification;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // $admin = User::updateOrCreate(
        //     ['email' => 'admin@taskflow.test'],
        //     [
        //         'name' => 'Alex Morgan',
        //         'password' => 'password',
        //         'role' => 'admin',
        //         'is_active' => true,
        //         'email_verified_at' => now(),
        //     ],
        // );

        $admin = User::updateOrCreate(
            ['email' => 'webmastercapetown@gmail.com'],
            [
                'name' => 'Lynn Scott',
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

        $manager = User::updateOrCreate(
            ['email' => 'priya@taskflow.test'],
            [
                'name' => 'Priya Nair',
                'password' => 'password',
                'role' => 'user',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $viewer = User::updateOrCreate(
            ['email' => 'sam@taskflow.test'],
            [
                'name' => 'Sam Rivera',
                'password' => 'password',
                'role' => 'user',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $business = Business::updateOrCreate(
            ['name' => 'TaskFlow Workspace'],
            [
                'slug' => 'taskflow-workspace',
                'description' => 'The shared workspace for the TaskFlow product and client delivery teams.',
                'status' => BusinessStatus::Active,
                'created_by' => $admin->id,
            ],
        );

        $this->syncMembers($business, [
            $admin->id => ['role' => BusinessRole::BusinessAdmin->value, 'is_active' => true],
            $member->id => ['role' => BusinessRole::ProjectManager->value, 'is_active' => true],
            $manager->id => ['role' => BusinessRole::Member->value, 'is_active' => true],
            $viewer->id => ['role' => BusinessRole::Viewer->value, 'is_active' => true],
        ]);

        $website = Project::firstOrCreate(
            ['business_id' => $business->id, 'name' => 'Website Redesign'],
            [
                'description' => 'Refresh the marketing website with a new design system and clearer messaging.',
                'owner_id' => $admin->id,
                'start_date' => now()->subWeeks(2)->toDateString(),
                'due_date' => now()->addWeeks(4)->toDateString(),
                'status' => ProjectStatus::Active,
            ],
        );

        $onboarding = Project::firstOrCreate(
            ['business_id' => $business->id, 'name' => 'Client Onboarding'],
            [
                'description' => 'Standardize the onboarding process for new client accounts.',
                'owner_id' => $member->id,
                'start_date' => now()->subWeek()->toDateString(),
                'due_date' => now()->addWeeks(2)->toDateString(),
                'status' => ProjectStatus::Planning,
            ],
        );

        $this->syncMembers($website, [
            $admin->id => ['role' => MemberRole::Manager->value],
            $member->id => ['role' => MemberRole::Member->value],
            $manager->id => ['role' => MemberRole::Member->value],
            $viewer->id => ['role' => MemberRole::Viewer->value],
        ]);

        $this->syncMembers($onboarding, [
            $member->id => ['role' => MemberRole::Manager->value],
            $admin->id => ['role' => MemberRole::Manager->value],
            $manager->id => ['role' => MemberRole::Member->value],
        ]);

        $websiteBoard = Board::updateOrCreate(
            ['project_id' => $website->id, 'name' => 'Website Sprint'],
            [
                'business_id' => $business->id,
                'description' => 'Design, copy and build work for the marketing site refresh.',
                'status' => BoardStatus::Active,
                'due_date' => now()->addWeeks(4)->toDateString(),
                'created_by' => $admin->id,
            ],
        );

        $onboardingBoard = Board::updateOrCreate(
            ['project_id' => $onboarding->id, 'name' => 'Onboarding Pipeline'],
            [
                'business_id' => $business->id,
                'description' => 'Track every step of bringing a new client on board.',
                'status' => BoardStatus::Active,
                'due_date' => now()->addWeeks(2)->toDateString(),
                'created_by' => $member->id,
            ],
        );

        foreach ([$websiteBoard, $onboardingBoard] as $board) {
            $this->seedColumns($board);
        }

        $this->syncMembers($websiteBoard, [
            $admin->id => ['role' => MemberRole::Manager->value],
            $member->id => ['role' => MemberRole::Member->value],
            $manager->id => ['role' => MemberRole::Member->value],
            $viewer->id => ['role' => MemberRole::Viewer->value],
        ]);

        $this->syncMembers($onboardingBoard, [
            $member->id => ['role' => MemberRole::Manager->value],
            $admin->id => ['role' => MemberRole::Manager->value],
            $manager->id => ['role' => MemberRole::Member->value],
        ]);

        $tasks = [
            [
                'title' => 'Draft the new homepage copy',
                'description' => 'Write the hero section, feature highlights and call to action.',
                'project_id' => $website->id,
                'board_id' => $websiteBoard->id,
                'column' => 'in-progress',
                'assigned_user_id' => $member->id,
                'assignees' => [$member->id, $manager->id],
                'status' => TaskStatus::InProgress,
                'priority' => TaskPriority::High,
                'start_date' => now()->subDays(3)->toDateString(),
                'due_date' => now()->addDays(3)->toDateString(),
                'completed_at' => null,
            ],
            [
                'title' => 'Review brand colour palette',
                'description' => 'Confirm accessible colour combinations for the refreshed design.',
                'project_id' => $website->id,
                'board_id' => $websiteBoard->id,
                'column' => 'to-do',
                'assigned_user_id' => $admin->id,
                'assignees' => [$admin->id],
                'status' => TaskStatus::Pending,
                'priority' => TaskPriority::Medium,
                'start_date' => now()->subDay()->toDateString(),
                'due_date' => now()->addDays(7)->toDateString(),
                'completed_at' => null,
            ],
            [
                'title' => 'Publish accessibility checklist',
                'description' => 'Share the accessibility checks every page must pass before launch.',
                'project_id' => $website->id,
                'board_id' => $websiteBoard->id,
                'column' => 'completed',
                'assigned_user_id' => $member->id,
                'assignees' => [$member->id],
                'status' => TaskStatus::Completed,
                'priority' => TaskPriority::Low,
                'start_date' => now()->subDays(10)->toDateString(),
                'due_date' => now()->subDays(2)->toDateString(),
                'completed_at' => now()->subDays(2),
            ],
            [
                'title' => 'Collect onboarding feedback',
                'description' => 'Interview two recent clients about their onboarding experience.',
                'project_id' => $onboarding->id,
                'board_id' => $onboardingBoard->id,
                'column' => 'to-do',
                'assigned_user_id' => $member->id,
                'assignees' => [$member->id, $viewer->id],
                'status' => TaskStatus::Pending,
                'priority' => TaskPriority::Critical,
                'start_date' => now()->subDays(5)->toDateString(),
                'due_date' => now()->subDays(4)->toDateString(),
                'completed_at' => null,
            ],
            [
                'title' => 'Build the onboarding checklist template',
                'description' => 'Create a reusable checklist for account managers.',
                'project_id' => $onboarding->id,
                'board_id' => $onboardingBoard->id,
                'column' => 'review',
                'assigned_user_id' => $admin->id,
                'assignees' => [$admin->id, $manager->id],
                'status' => TaskStatus::Blocked,
                'priority' => TaskPriority::High,
                'start_date' => now()->subDays(2)->toDateString(),
                'due_date' => now()->addDays(10)->toDateString(),
                'completed_at' => null,
            ],
            [
                'title' => 'Schedule kick-off meeting',
                'description' => 'Book a kick-off call with the client success team.',
                'project_id' => $onboarding->id,
                'board_id' => $onboardingBoard->id,
                'column' => 'completed',
                'assigned_user_id' => $member->id,
                'assignees' => [$member->id],
                'status' => TaskStatus::Completed,
                'priority' => TaskPriority::Medium,
                'start_date' => now()->subDays(3)->toDateString(),
                'due_date' => now()->addDay()->toDateString(),
                'completed_at' => now(),
            ],
        ];

        $seededTasks = collect();

        foreach ($tasks as $definition) {
            $board = Board::query()->findOrFail($definition['board_id']);
            $column = $board->columns()->where('slug', $definition['column'])->firstOrFail();

            $task = Task::updateOrCreate(
                [
                    'project_id' => $definition['project_id'],
                    'title' => $definition['title'],
                ],
                [
                    'business_id' => $business->id,
                    'description' => $definition['description'],
                    'board_id' => $definition['board_id'],
                    'board_column_id' => $column->id,
                    'assigned_user_id' => $definition['assigned_user_id'],
                    'status' => $definition['status'],
                    'priority' => $definition['priority'],
                    'start_date' => $definition['start_date'],
                    'due_date' => $definition['due_date'],
                    'completed_at' => $definition['completed_at'],
                ],
            );

            $task->syncAssignees($definition['assignees']);

            $seededTasks->push($task);
        }

        $this->seedComments($seededTasks, $admin, $member);
        $this->seedActivities($seededTasks, $admin, $member);
        $this->seedNotifications([$admin, $member, $manager, $viewer]);

        $this->call(LearningSeeder::class);
    }

    /**
     * Attach members and keep their pivot roles in sync.
     *
     * @param  Model  $model
     * @param  array<int, array<string, mixed>>  $members
     */
    protected function syncMembers($model, array $members): void
    {
        $model->members()->syncWithoutDetaching($members);

        foreach ($members as $userId => $attributes) {
            $model->members()->updateExistingPivot($userId, $attributes);
        }
    }

    /**
     * Ensure the board has its default workflow columns.
     */
    protected function seedColumns(Board $board): void
    {
        $columns = [
            ['name' => 'To Do', 'slug' => 'to-do', 'color' => 'zinc', 'maps_to' => TaskStatus::Pending->value, 'is_completed' => false],
            ['name' => 'In Progress', 'slug' => 'in-progress', 'color' => 'blue', 'maps_to' => TaskStatus::InProgress->value, 'is_completed' => false],
            ['name' => 'Review', 'slug' => 'review', 'color' => 'amber', 'maps_to' => TaskStatus::InProgress->value, 'is_completed' => false],
            ['name' => 'Completed', 'slug' => 'completed', 'color' => 'green', 'maps_to' => TaskStatus::Completed->value, 'is_completed' => true],
        ];

        foreach ($columns as $position => $column) {
            $board->columns()->updateOrCreate(
                ['slug' => $column['slug']],
                [...$column, 'position' => $position],
            );
        }
    }

    /**
     * Add a few sample comments to the busiest tasks.
     *
     * @param  Collection<int, Task>  $tasks
     */
    protected function seedComments($tasks, User $admin, User $member): void
    {
        $homepage = $tasks->firstWhere('title', 'Draft the new homepage copy');
        $feedback = $tasks->firstWhere('title', 'Collect onboarding feedback');

        if ($homepage !== null) {
            Comment::firstOrCreate(
                ['commentable_type' => Task::class, 'commentable_id' => $homepage->id, 'user_id' => $admin->id, 'body' => 'The new hero direction reads well. Can we tighten the second paragraph before review?'],
                ['created_at' => now()->subDay(), 'updated_at' => now()->subDay()],
            );

            Comment::firstOrCreate(
                ['commentable_type' => Task::class, 'commentable_id' => $homepage->id, 'user_id' => $member->id, 'body' => 'Yes, I will trim it and add the customer quote before the next check-in.'],
                ['created_at' => now()->subHours(20), 'updated_at' => now()->subHours(20)],
            );
        }

        if ($feedback !== null) {
            Comment::firstOrCreate(
                ['commentable_type' => Task::class, 'commentable_id' => $feedback->id, 'user_id' => $member->id, 'body' => 'Two interviews are booked for Thursday. I will summarise the themes here afterwards.'],
                ['created_at' => now()->subHours(6), 'updated_at' => now()->subHours(6)],
            );
        }
    }

    /**
     * Add sample activity timeline entries.
     *
     * @param  Collection<int, Task>  $tasks
     */
    protected function seedActivities($tasks, User $admin, User $member): void
    {
        $homepage = $tasks->firstWhere('title', 'Draft the new homepage copy');
        $checklist = $tasks->firstWhere('title', 'Publish accessibility checklist');

        if ($homepage !== null) {
            Activity::firstOrCreate(
                [
                    'subject_type' => Task::class,
                    'subject_id' => $homepage->id,
                    'action' => 'created',
                ],
                [
                    'user_id' => $admin->id,
                    'description' => 'created the task',
                    'meta' => null,
                    'created_at' => now()->subDays(3),
                    'updated_at' => now()->subDays(3),
                ],
            );
        }

        if ($checklist !== null) {
            Activity::firstOrCreate(
                [
                    'subject_type' => Task::class,
                    'subject_id' => $checklist->id,
                    'action' => 'status_changed',
                ],
                [
                    'user_id' => $member->id,
                    'description' => 'moved the task from In Progress to Completed',
                    'meta' => ['from' => TaskStatus::InProgress->value, 'to' => TaskStatus::Completed->value],
                    'created_at' => now()->subDays(2),
                    'updated_at' => now()->subDays(2),
                ],
            );
        }
    }

    /**
     * Give each demo account a welcome notification.
     *
     * @param  array<int, User>  $users
     */
    protected function seedNotifications(array $users): void
    {
        foreach ($users as $user) {
            if ($user->notifications()->exists()) {
                continue;
            }

            $user->notifications()->create([
                'id' => Str::uuid()->toString(),
                'type' => TaskFlowNotification::class,
                'data' => [
                    'title' => __('Welcome to your notification centre'),
                    'body' => __('Comments, assignments, deadlines and status changes will appear here.'),
                    'url' => route('notifications.index'),
                    'category' => NotificationCategory::Assignments->value,
                    'icon' => NotificationCategory::Assignments->icon(),
                    'actor_name' => null,
                    'sent_at' => now()->toIso8601String(),
                ],
                'read_at' => null,
            ]);
        }
    }
}
