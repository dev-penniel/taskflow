<?php

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Livewire\Livewire;

test('regular users only see their own tasks on the kanban board', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    Task::factory()->create([
        'assigned_user_id' => $user->id,
        'title' => 'My assigned task',
        'status' => TaskStatus::InProgress,
    ]);

    Task::factory()->create([
        'assigned_user_id' => $otherUser->id,
        'title' => 'Someone elses task',
    ]);

    $this->actingAs($user);

    Livewire::test('pages::my-tasks.index')
        ->assertSee('My assigned task')
        ->assertDontSee('Someone elses task');
});

test('regular users can move their own tasks between kanban columns', function () {
    $user = User::factory()->create();
    $task = Task::factory()->create([
        'assigned_user_id' => $user->id,
        'status' => TaskStatus::Pending,
        'completed_at' => null,
    ]);

    $this->actingAs($user);

    Livewire::test('pages::my-tasks.index')
        ->call('moveTask', $task->id, TaskStatus::InProgress->value)
        ->assertHasNoErrors();

    expect($task->fresh()->status)->toBe(TaskStatus::InProgress);
});

test('moving a task into the completed column from my tasks records its completion time', function () {
    $user = User::factory()->create();
    $task = Task::factory()->create([
        'assigned_user_id' => $user->id,
        'status' => TaskStatus::Pending,
        'completed_at' => null,
    ]);

    $this->actingAs($user);

    Livewire::test('pages::my-tasks.index')
        ->call('moveTask', $task->id, TaskStatus::Completed->value)
        ->assertHasNoErrors();

    expect($task->fresh()->status)->toBe(TaskStatus::Completed)
        ->and($task->fresh()->completed_at)->not->toBeNull();
});

test('regular users cannot move tasks assigned to someone else from my tasks', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $otherTask = Task::factory()->create([
        'assigned_user_id' => $otherUser->id,
        'status' => TaskStatus::Pending,
    ]);

    $this->actingAs($user);

    Livewire::test('pages::my-tasks.index')
        ->call('moveTask', $otherTask->id, TaskStatus::Completed->value)
        ->assertStatus(404);

    expect($otherTask->fresh()->status)->toBe(TaskStatus::Pending);
});

test('the my tasks kanban rejects invalid task statuses', function () {
    $user = User::factory()->create();
    $task = Task::factory()->create([
        'assigned_user_id' => $user->id,
        'status' => TaskStatus::Pending,
    ]);

    $this->actingAs($user);

    Livewire::test('pages::my-tasks.index')
        ->call('moveTask', $task->id, 'not-a-status')
        ->assertHasErrors('status');

    expect($task->fresh()->status)->toBe(TaskStatus::Pending);
});
