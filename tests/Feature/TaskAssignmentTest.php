<?php

use App\Enums\BusinessRole;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Board;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskFlowNotification;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('managers can create tasks with multiple assignees, priorities and dates', function () {
    Notification::fake();

    $manager = User::factory()->create();
    $primary = User::factory()->create();
    $secondary = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);

    foreach ([$primary, $secondary] as $assignee) {
        $project->business->members()->attach($assignee->id, [
            'role' => BusinessRole::Member->value,
            'is_active' => true,
        ]);
    }

    $startDate = today()->toDateString();
    $dueDate = today()->addWeek()->toDateString();

    $this->actingAs($manager);

    Livewire::test('pages::tasks.create')
        ->set('title', 'Prepare the release notes')
        ->set('description', 'Summarise the release for customers.')
        ->set('project_id', (string) $project->id)
        ->set('assigned_user_id', (string) $primary->id)
        ->set('assignee_ids', [(string) $secondary->id])
        ->set('status', TaskStatus::Pending->value)
        ->set('priority', TaskPriority::Critical->value)
        ->set('start_date', $startDate)
        ->set('due_date', $dueDate)
        ->call('save')
        ->assertHasNoErrors();

    $task = Task::query()->where('title', 'Prepare the release notes')->firstOrFail();

    expect($task->business_id)->toBe($project->business_id)
        ->and($task->assigned_user_id)->toBe($primary->id)
        ->and($task->priority)->toBe(TaskPriority::Critical)
        ->and($task->start_date->toDateString())->toBe($startDate)
        ->and($task->due_date->toDateString())->toBe($dueDate)
        ->and($task->assignees()->pluck('users.id')->sort()->values()->all())
        ->toBe(collect([$primary->id, $secondary->id])->sort()->values()->all());

    Notification::assertSentTo($primary, TaskFlowNotification::class);
    Notification::assertSentTo($secondary, TaskFlowNotification::class);
    Notification::assertNotSentTo($manager, TaskFlowNotification::class);
});

test('editing a task only notifies newly added assignees', function () {
    Notification::fake();

    $manager = User::factory()->create();
    $existing = User::factory()->create();
    $added = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);

    foreach ([$existing, $added] as $assignee) {
        $project->business->members()->attach($assignee->id, [
            'role' => BusinessRole::Member->value,
            'is_active' => true,
        ]);
    }

    $task = Task::factory()->create([
        'project_id' => $project->id,
        'assigned_user_id' => $existing->id,
    ]);

    $task->syncAssignees([$existing->id]);

    $this->actingAs($manager);

    Livewire::test('pages::tasks.edit', ['task' => $task])
        ->set('assigned_user_id', (string) $existing->id)
        ->set('assignee_ids', [(string) $added->id])
        ->call('save')
        ->assertHasNoErrors();

    expect($task->fresh()->assignees()->pluck('users.id')->sort()->values()->all())
        ->toBe(collect([$existing->id, $added->id])->sort()->values()->all())
        ->and($task->activities()->where('action', 'assigned')->exists())->toBeTrue();

    Notification::assertSentTo($added, TaskFlowNotification::class);
    Notification::assertNotSentTo($existing, TaskFlowNotification::class);
});

test('status and priority changes are recorded in the task timeline', function () {
    Notification::fake();

    $manager = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'assigned_user_id' => $manager->id,
        'status' => TaskStatus::Pending,
        'priority' => TaskPriority::Low,
        'completed_at' => null,
    ]);

    $this->actingAs($manager);

    Livewire::test('pages::tasks.edit', ['task' => $task])
        ->set('status', TaskStatus::InProgress->value)
        ->set('priority', TaskPriority::High->value)
        ->call('save')
        ->assertHasNoErrors();

    $task->refresh();

    expect($task->status)->toBe(TaskStatus::InProgress)
        ->and($task->priority)->toBe(TaskPriority::High)
        ->and($task->activities()->where('action', 'status_changed')->count())->toBe(1)
        ->and($task->activities()->where('action', 'priority_changed')->count())->toBe(1);
});

test('task due dates must not precede the start date', function () {
    $manager = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);

    $this->actingAs($manager);

    Livewire::test('pages::tasks.create')
        ->set('title', 'Impossible schedule')
        ->set('project_id', (string) $project->id)
        ->set('assigned_user_id', (string) $manager->id)
        ->set('status', TaskStatus::Pending->value)
        ->set('priority', TaskPriority::Medium->value)
        ->set('start_date', today()->toDateString())
        ->set('due_date', today()->subDay()->toDateString())
        ->call('save')
        ->assertHasErrors('due_date');

    $this->assertDatabaseMissing('tasks', ['title' => 'Impossible schedule']);
});

test('business members cannot see projects, boards or tasks they are not part of', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'board_id' => $board->id,
        'board_column_id' => $board->columns()->first()->id,
        'assigned_user_id' => $owner->id,
    ]);

    $businessMember = User::factory()->create();

    $project->business->members()->attach($businessMember->id, [
        'role' => BusinessRole::Member->value,
        'is_active' => true,
    ]);

    expect($businessMember->can('view', $project))->toBeFalse()
        ->and($businessMember->can('view', $board))->toBeFalse()
        ->and($businessMember->can('view', $task))->toBeFalse();

    $this->actingAs($businessMember)
        ->get(route('projects.show', $project))
        ->assertForbidden();

    $this->actingAs($businessMember)
        ->get(route('boards.show', $board))
        ->assertForbidden();

    $this->actingAs($businessMember)
        ->get(route('tasks.show', $task))
        ->assertForbidden();
});

test('business administrators can view every project and board in their business', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);
    $administrator = User::factory()->create();

    $project->business->members()->attach($administrator->id, [
        'role' => BusinessRole::BusinessAdmin->value,
        'is_active' => true,
    ]);

    expect($administrator->can('view', $project))->toBeTrue()
        ->and($administrator->can('view', $board))->toBeTrue()
        ->and($administrator->can('update', $project))->toBeTrue()
        ->and($administrator->can('update', $board))->toBeTrue();
});

test('task cards are tinted by their priority', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);

    Task::factory()->create([
        'project_id' => $project->id,
        'assigned_user_id' => $owner->id,
        'priority' => TaskPriority::Critical,
    ]);

    $this->actingAs($owner);

    Livewire::test('pages::tasks.index')
        ->assertSee('bg-red-50/40', false)
        ->assertSee('bg-red-400', false);
});
