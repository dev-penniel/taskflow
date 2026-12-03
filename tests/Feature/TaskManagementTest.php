<?php

use App\Enums\BusinessRole;
use App\Enums\MemberRole;
use App\Enums\Permission;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Livewire\Livewire;

test('administrators can create and assign tasks', function () {
    $admin = User::factory()->admin()->create();
    $assignee = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $admin->id]);

    $this->actingAs($admin);

    Livewire::test('pages::tasks.create')
        ->set('title', 'Prepare launch checklist')
        ->set('description', 'Confirm every launch requirement is met.')
        ->set('project_id', (string) $project->id)
        ->set('assigned_user_id', (string) $assignee->id)
        ->set('status', TaskStatus::Pending->value)
        ->set('due_date', now()->addWeek()->toDateString())
        ->call('save')
        ->assertHasNoErrors();

    $task = Task::where('title', 'Prepare launch checklist')->firstOrFail();

    expect($task->project_id)->toBe($project->id)
        ->and($task->assigned_user_id)->toBe($assignee->id)
        ->and($task->status)->toBe(TaskStatus::Pending);
});

test('regular users cannot create tasks', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('tasks.create'))->assertForbidden();
});

test('task forms reject projects the user cannot see', function () {
    $user = User::factory()->create(['permissions' => [
        Permission::CreateTasks->value,
        Permission::ManageTasks->value,
    ]]);

    $visibleProject = Project::factory()->create();
    $visibleProject->business->members()->attach($user->id, [
        'role' => BusinessRole::Member->value,
        'is_active' => true,
    ]);
    $visibleProject->members()->attach($user->id, ['role' => MemberRole::Member->value]);

    $hiddenProject = Project::factory()->create();

    $task = Task::factory()->create([
        'project_id' => $visibleProject->id,
        'assigned_user_id' => $user->id,
    ]);

    $this->actingAs($user);

    Livewire::test('pages::tasks.create')
        ->set('title', 'Hidden project task')
        ->set('project_id', (string) $hiddenProject->id)
        ->set('assigned_user_id', (string) $user->id)
        ->set('status', TaskStatus::Pending->value)
        ->call('save')
        ->assertHasErrors('project_id');

    expect(Task::where('title', 'Hidden project task')->exists())->toBeFalse();

    Livewire::test('pages::tasks.edit', ['task' => $task])
        ->set('project_id', (string) $hiddenProject->id)
        ->call('save')
        ->assertHasErrors('project_id');

    expect($task->fresh()->project_id)->toBe($visibleProject->id);
});

test('regular users only see tasks assigned to them', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $ownTask = Task::factory()->create(['assigned_user_id' => $user->id]);
    $otherTask = Task::factory()->create(['assigned_user_id' => $other->id]);

    $this->actingAs($user)->get(route('tasks.show', $ownTask))->assertOk();
    $this->actingAs($user)->get(route('tasks.show', $otherTask))->assertForbidden();
});

test('regular users can update the status of their own tasks', function () {
    $user = User::factory()->create();
    $task = Task::factory()->create([
        'assigned_user_id' => $user->id,
        'status' => TaskStatus::Pending,
        'completed_at' => null,
    ]);

    $this->actingAs($user);

    Livewire::test('pages::tasks.show', ['task' => $task])
        ->set('status', TaskStatus::Completed->value)
        ->call('updateStatus')
        ->assertHasNoErrors();

    $task->refresh();

    expect($task->status)->toBe(TaskStatus::Completed)
        ->and($task->completed_at)->not->toBeNull();
});

test('administrators can move tasks between kanban columns', function () {
    $admin = User::factory()->admin()->create();
    $task = Task::factory()->create([
        'status' => TaskStatus::Pending,
        'completed_at' => null,
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::tasks.index')
        ->call('moveTask', $task->id, TaskStatus::InProgress->value)
        ->assertHasNoErrors();

    expect($task->fresh()->status)->toBe(TaskStatus::InProgress)
        ->and($task->fresh()->completed_at)->toBeNull();
});

test('moving a task into the completed column records and clears its completion time', function () {
    $admin = User::factory()->admin()->create();
    $task = Task::factory()->create([
        'status' => TaskStatus::Pending,
        'completed_at' => null,
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::tasks.index')
        ->call('moveTask', $task->id, TaskStatus::Completed->value)
        ->assertHasNoErrors();

    expect($task->fresh()->status)->toBe(TaskStatus::Completed)
        ->and($task->fresh()->completed_at)->not->toBeNull();

    Livewire::test('pages::tasks.index')
        ->call('moveTask', $task->id, TaskStatus::Pending->value)
        ->assertHasNoErrors();

    expect($task->fresh()->status)->toBe(TaskStatus::Pending)
        ->and($task->fresh()->completed_at)->toBeNull();
});

test('the kanban board rejects invalid task statuses', function () {
    $admin = User::factory()->admin()->create();
    $task = Task::factory()->create(['status' => TaskStatus::Pending]);

    $this->actingAs($admin);

    Livewire::test('pages::tasks.index')
        ->call('moveTask', $task->id, 'not-a-status')
        ->assertHasErrors('status');

    expect($task->fresh()->status)->toBe(TaskStatus::Pending);
});

test('regular users cannot update administrative task details', function () {
    $user = User::factory()->create();
    $task = Task::factory()->create(['assigned_user_id' => $user->id]);

    $this->actingAs($user)->get(route('tasks.edit', $task))->assertForbidden();
});

test('administrators can update task assignments', function () {
    $admin = User::factory()->admin()->create();
    $assignee = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $admin->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'assigned_user_id' => $admin->id,
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::tasks.edit', ['task' => $task])
        ->set('assigned_user_id', (string) $assignee->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($task->fresh()->assigned_user_id)->toBe($assignee->id);
});

test('moving a completed task back to pending clears the completed date', function () {
    $admin = User::factory()->admin()->create();
    $task = Task::factory()->completed()->create();

    $this->actingAs($admin);

    Livewire::test('pages::tasks.edit', ['task' => $task])
        ->set('status', TaskStatus::Pending->value)
        ->call('save')
        ->assertHasNoErrors();

    expect($task->fresh()->completed_at)->toBeNull();
});

test('overdue tasks exclude completed and future tasks', function () {
    $user = User::factory()->create();

    $overdue = Task::factory()->overdue()->create(['assigned_user_id' => $user->id]);
    $completed = Task::factory()->completed()->create([
        'assigned_user_id' => $user->id,
        'due_date' => now()->subWeek()->toDateString(),
    ]);
    $future = Task::factory()->create([
        'assigned_user_id' => $user->id,
        'due_date' => now()->addWeek()->toDateString(),
    ]);

    $overdueIds = Task::overdue()->pluck('id');

    expect($overdueIds)->toContain($overdue->id)
        ->not->toContain($completed->id)
        ->not->toContain($future->id);
});
