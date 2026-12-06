<?php

use App\Enums\BoardStatus;
use App\Enums\BusinessRole;
use App\Enums\BusinessStatus;
use App\Enums\MemberRole;
use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Board;
use App\Models\Business;
use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Models\Project;
use App\Models\Task;
use App\Models\Tutorial;
use App\Models\User;

function browserAdmin(): User
{
    $user = User::factory()->admin()->create([
        'email' => 'browser-admin@example.com',
        'password' => 'password',
    ]);

    $business = Business::query()->create([
        'name' => 'Browser Workspace',
        'slug' => 'browser-workspace',
        'description' => 'Browser test workspace',
        'status' => BusinessStatus::Active,
        'created_by' => $user->id,
    ]);

    $business->members()->attach($user->id, [
        'role' => BusinessRole::BusinessAdmin->value,
        'is_active' => true,
    ]);

    return $user->fresh();
}

function browserFixtures(User $admin): array
{
    $business = Business::query()->where('slug', 'browser-workspace')->firstOrFail();

    $project = Project::query()->create([
        'business_id' => $business->id,
        'name' => 'Browser Project',
        'description' => 'Project for browser smoke tests',
        'owner_id' => $admin->id,
        'start_date' => now()->toDateString(),
        'due_date' => now()->addWeek()->toDateString(),
        'status' => ProjectStatus::Active,
    ]);
    $project->members()->attach($admin->id, ['role' => MemberRole::Manager->value]);

    $board = Board::query()->create([
        'business_id' => $business->id,
        'project_id' => $project->id,
        'name' => 'Browser Board',
        'description' => 'Board for browser smoke tests',
        'status' => BoardStatus::Active,
        'due_date' => now()->addWeek()->toDateString(),
        'created_by' => $admin->id,
    ]);
    $board->createDefaultColumns();
    $board->members()->attach($admin->id, ['role' => MemberRole::Manager->value]);

    $column = $board->columns()->firstOrFail();
    $task = Task::query()->create([
        'business_id' => $business->id,
        'project_id' => $project->id,
        'board_id' => $board->id,
        'board_column_id' => $column->id,
        'title' => 'Browser Task',
        'description' => 'Task for browser smoke tests',
        'assigned_user_id' => $admin->id,
        'status' => TaskStatus::Pending,
        'priority' => 'medium',
        'start_date' => now()->toDateString(),
        'due_date' => now()->addDays(2)->toDateString(),
    ]);
    $task->syncAssignees([$admin->id]);

    $category = KnowledgeCategory::query()->create([
        'name' => 'Getting Started',
        'slug' => 'getting-started',
        'description' => 'Intro',
        'position' => 1,
        'is_active' => true,
    ]);

    $article = KnowledgeArticle::query()->create([
        'knowledge_category_id' => $category->id,
        'title' => 'Welcome Article',
        'slug' => 'welcome-article',
        'excerpt' => 'Summary',
        'body' => '<p>Welcome content</p>',
        'is_featured' => true,
        'is_published' => true,
        'position' => 1,
        'created_by' => $admin->id,
        'updated_by' => $admin->id,
        'published_at' => now(),
    ]);

    $tutorial = Tutorial::query()->create([
        'title' => 'Welcome Tutorial',
        'slug' => 'welcome-tutorial',
        'description' => 'Tutorial summary',
        'is_active' => true,
        'position' => 1,
    ]);

    return compact('business', 'project', 'board', 'task', 'category', 'article', 'tutorial');
}

it('loads guest pages', function () {
    visit('/')->assertSee('TaskFlow');
    visit('/login')->assertSee('Log in');
    visit('/register')->assertSee('Create');
    visit('/forgot-password')->assertSee('Forgot');
});

it('loads all authenticated pages and can create boards consecutively without refresh', function () {
    $admin = browserAdmin();
    $fixtures = browserFixtures($admin);

    $page = visit('/login')
        ->type('email', $admin->email)
        ->type('password', 'password')
        ->press('Log in')
        ->assertPathBeginsWith('/dashboard')
        ->assertSee('Dashboard');

    $pages = [
        ['/my-tasks', 'My Tasks'],
        ['/notifications', 'Notifications'],
        ['/settings/notifications', 'Notification'],
        ['/help', 'Help'],
        ['/help/'.$fixtures['article']->slug, 'Welcome Article'],
        ['/businesses', 'Businesses'],
        ['/businesses/create', 'Create'],
        ['/businesses/'.$fixtures['business']->id.'/edit', 'Manage Business'],
        ['/users', 'Users'],
        ['/users/create', 'Create'],
        ['/users/'.$admin->id.'/edit', 'Edit User'],
        ['/projects', 'Projects'],
        ['/projects/create', 'Create'],
        ['/projects/'.$fixtures['project']->id, 'Browser Project'],
        ['/projects/'.$fixtures['project']->id.'/edit', 'Edit Project'],
        ['/boards', 'Boards'],
        ['/boards/'.$fixtures['board']->id, 'Browser Board'],
        ['/boards/'.$fixtures['board']->id.'/edit', 'Edit Board'],
        ['/tasks', 'Tasks'],
        ['/tasks/create', 'Create'],
        ['/tasks/'.$fixtures['task']->id, 'Browser Task'],
        ['/tasks/'.$fixtures['task']->id.'/edit', 'Edit Task'],
        ['/reports', 'Report'],
        ['/settings/profile', 'Profile'],
        ['/settings/appearance', 'Appearance'],
        ['/settings/tutorials', 'Tutorial'],
        ['/settings/teams', 'Team'],
        ['/manage/learning/articles', 'Articles'],
        ['/manage/learning/articles/create', 'New article'],
        ['/manage/learning/articles/'.$fixtures['article']->slug.'/edit', 'Edit article'],
        ['/manage/learning/categories', 'Categories'],
        ['/manage/learning/tutorials', 'Tutorials'],
        ['/manage/learning/tutorials/create', 'New tutorial'],
        ['/manage/learning/tutorials/'.$fixtures['tutorial']->slug.'/edit', 'Edit tutorial'],
        ['/manage/learning/settings', 'Learning'],
    ];

    foreach ($pages as [$url, $text]) {
        $page->navigate($url)->assertSee($text);
    }

    // Regression: after creating a board, user should be able to create another without refreshing.
    $page->navigate('/boards/create?project='.$fixtures['project']->id)
        ->assertSee('Create Board')
        ->fill('[data-flux-control] input[type="text"]', 'UI Board 1')
        ->press('Create Board')
        ->assertSee('UI Board 1');

    $page->navigate('/boards/create?project='.$fixtures['project']->id)
        ->assertSee('Create Board')
        ->fill('[data-flux-control] input[type="text"]', 'UI Board 2')
        ->press('Create Board')
        ->assertSee('UI Board 2');

    $page->navigate('/boards')
        ->assertSee('UI Board 1')
        ->assertSee('UI Board 2');
});

