<?php

use App\Enums\BusinessRole;
use App\Enums\MemberRole;
use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskFlowNotification;
use Illuminate\Support\Facades\Notification;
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
    $comment = Comment::factory()->create([
        'commentable_type' => Task::class,
        'commentable_id' => $task->id,
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::projects.edit', ['project' => $project])
        ->call('deleteProject');

    $this->assertDatabaseMissing('projects', ['id' => $project->id]);
    $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    $this->assertDatabaseMissing('comments', ['id' => $comment->id]);
});

test('regular users cannot manage projects', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();

    $this->actingAs($user)->get(route('projects.edit', $project))->assertForbidden();
});

test('project managers can add, update and remove project members', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);

    $project->business->members()->attach($member->id, [
        'role' => BusinessRole::Member->value,
        'is_active' => true,
    ]);

    $this->actingAs($owner);

    Livewire::test('pages::projects.show', ['project' => $project])
        ->set('member_id', (string) $member->id)
        ->set('member_role', MemberRole::Member->value)
        ->call('addMember')
        ->assertHasNoErrors();

    expect($project->members()->whereKey($member->id)->first()->pivot->role)
        ->toBe(MemberRole::Member->value);

    Livewire::test('pages::projects.show', ['project' => $project])
        ->call('updateMemberRole', $member->id, MemberRole::Viewer->value)
        ->assertHasNoErrors();

    expect($project->members()->whereKey($member->id)->first()->pivot->role)
        ->toBe(MemberRole::Viewer->value);

    Livewire::test('pages::projects.show', ['project' => $project])
        ->call('removeMember', $member->id)
        ->assertHasNoErrors();

    expect($project->members()->whereKey($member->id)->exists())->toBeFalse();
});

test('the project owner cannot be removed from the project', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);

    $this->actingAs($owner);

    Livewire::test('pages::projects.show', ['project' => $project])
        ->call('removeMember', $owner->id)
        ->assertHasNoErrors();

    expect($project->members()->whereKey($owner->id)->exists())->toBeTrue();
});

test('projects can be completed, reopened, archived and restored', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);

    $this->actingAs($owner);

    Livewire::test('pages::projects.show', ['project' => $project])
        ->call('completeProject')
        ->assertHasNoErrors();

    expect($project->fresh()->status)->toBe(ProjectStatus::Completed)
        ->and($project->fresh()->completed_at)->not->toBeNull();

    Livewire::test('pages::projects.show', ['project' => $project])
        ->call('reopenProject')
        ->assertHasNoErrors();

    expect($project->fresh()->status)->toBe(ProjectStatus::Active)
        ->and($project->fresh()->completed_at)->toBeNull();

    Livewire::test('pages::projects.show', ['project' => $project])
        ->call('archiveProject')
        ->assertHasNoErrors();

    expect($project->fresh()->archived_at)->not->toBeNull()
        ->and($project->fresh()->isArchived())->toBeTrue();

    Livewire::test('pages::projects.show', ['project' => $project])
        ->call('restoreProject')
        ->assertHasNoErrors();

    expect($project->fresh()->archived_at)->toBeNull();
});

test('project progress reflects completed tasks', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);

    Task::factory()->create([
        'project_id' => $project->id,
        'status' => TaskStatus::Pending,
    ]);

    Task::factory()->completed()->create([
        'project_id' => $project->id,
    ]);

    expect($project->progress())->toBe(50);
});

test('changing a project owner notifies the new owner', function () {
    Notification::fake();

    $owner = User::factory()->create();
    $newOwner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);

    $project->business->members()->attach($newOwner->id, [
        'role' => BusinessRole::Member->value,
        'is_active' => true,
    ]);

    $this->actingAs($owner);

    Livewire::test('pages::projects.edit', ['project' => $project])
        ->set('owner_id', (string) $newOwner->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($project->fresh()->owner_id)->toBe($newOwner->id)
        ->and($project->members()->whereKey($newOwner->id)->exists())->toBeTrue();

    Notification::assertSentTo($newOwner, TaskFlowNotification::class);
    Notification::assertNotSentTo($owner, TaskFlowNotification::class);
});
