<?php

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Livewire\Livewire;

test('administrators can create projects', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();

    $this->actingAs($admin);

    Livewire::test('pages::projects.create')
        ->set('name', 'New Website')
        ->set('description', 'A refreshed marketing website.')
        ->set('owner_id', (string) $owner->id)
        ->set('start_date', now()->toDateString())
        ->set('due_date', now()->addMonth()->toDateString())
        ->set('status', ProjectStatus::Active->value)
        ->call('save')
        ->assertHasNoErrors();

    $project = Project::where('name', 'New Website')->firstOrFail();

    expect($project->owner_id)->toBe($owner->id)
        ->and($project->status)->toBe(ProjectStatus::Active);
});

test('project due date must not be before the start date', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    Livewire::test('pages::projects.create')
        ->set('name', 'Invalid Project')
        ->set('owner_id', (string) $admin->id)
        ->set('start_date', now()->toDateString())
        ->set('due_date', now()->subDay()->toDateString())
        ->set('status', ProjectStatus::Planning->value)
        ->call('save')
        ->assertHasErrors('due_date');

    $this->assertDatabaseMissing('projects', ['name' => 'Invalid Project']);
});

test('administrators can update projects', function () {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create(['owner_id' => $admin->id]);

    $this->actingAs($admin);

    Livewire::test('pages::projects.edit', ['project' => $project])
        ->set('name', 'Updated Project')
        ->set('status', ProjectStatus::Completed->value)
        ->call('save')
        ->assertHasNoErrors();

    $project->refresh();

    expect($project->name)->toBe('Updated Project')
        ->and($project->status)->toBe(ProjectStatus::Completed);
});

test('deleting a project deletes its tasks', function () {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create(['owner_id' => $admin->id]);
    $task = Task::factory()->create(['project_id' => $project->id]);

    $this->actingAs($admin);

    Livewire::test('pages::projects.edit', ['project' => $project])
        ->call('deleteProject');

    $this->assertDatabaseMissing('projects', ['id' => $project->id]);
    $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
});

test('regular users cannot manage projects', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();

    $this->actingAs($user)->get(route('projects.edit', $project))->assertForbidden();
});
