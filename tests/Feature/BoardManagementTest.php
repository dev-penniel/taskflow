<?php

use App\Enums\BoardStatus;
use App\Enums\BusinessRole;
use App\Enums\MemberRole;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Board;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskFlowMailNotification;
use App\Notifications\TaskFlowNotification;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('project managers can create a board with default workflow columns', function () {
    $manager = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);

    $this->actingAs($manager);

    Livewire::test('pages::boards.create')
        ->set('project_id', (string) $project->id)
        ->set('name', 'Delivery Board')
        ->set('description', 'Tracks delivery work.')
        ->set('status', BoardStatus::Active->value)
        ->set('due_date', now()->addMonth()->toDateString())
        ->call('save')
        ->assertHasNoErrors();

    $board = Board::query()->where('name', 'Delivery Board')->firstOrFail();

    expect($board->business_id)->toBe($project->business_id)
        ->and($board->project_id)->toBe($project->id)
        ->and($board->columns()->count())->toBe(4)
        ->and($board->columns()->where('is_completed', true)->count())->toBe(1)
        ->and($board->members()->whereKey($manager->id)->exists())->toBeTrue();
});

test('users outside the business cannot view or edit a board', function () {
    $board = Board::factory()->create();
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->get(route('boards.show', $board))
        ->assertForbidden();

    $this->actingAs($outsider)
        ->get(route('boards.edit', $board))
        ->assertForbidden();
});

test('board viewers can read but not manage or contribute', function () {
    $board = Board::factory()->create();
    $viewer = User::factory()->create();

    $board->business->members()->attach($viewer->id, [
        'role' => BusinessRole::Member->value,
        'is_active' => true,
    ]);

    $board->members()->attach($viewer->id, ['role' => MemberRole::Viewer->value]);

    $task = Task::factory()->create([
        'project_id' => $board->project_id,
        'board_id' => $board->id,
        'board_column_id' => $board->columns()->first()->id,
    ]);

    expect($viewer->can('view', $board))->toBeTrue()
        ->and($viewer->can('update', $board))->toBeFalse()
        ->and($viewer->can('comment', $board))->toBeFalse()
        ->and($viewer->can('upload', $board))->toBeFalse()
        ->and($viewer->can('updateStatus', $task))->toBeFalse();

    $this->actingAs($viewer)
        ->get(route('boards.edit', $board))
        ->assertForbidden();
});

test('board managers can add and remove members', function () {
    Notification::fake();

    $manager = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);
    $member = User::factory()->create();

    $board->business->members()->attach($member->id, [
        'role' => BusinessRole::Member->value,
        'is_active' => true,
    ]);

    $this->actingAs($manager);

    Livewire::test('pages::boards.edit', ['board' => $board])
        ->set('member_id', (string) $member->id)
        ->set('member_role', MemberRole::Viewer->value)
        ->call('addMember')
        ->assertHasNoErrors();

    expect($board->members()->whereKey($member->id)->first()->pivot->role)
        ->toBe(MemberRole::Viewer->value);

    Notification::assertSentTo($member, TaskFlowNotification::class);
    Notification::assertSentTo($member, TaskFlowMailNotification::class);

    Livewire::test('pages::boards.edit', ['board' => $board])
        ->call('updateMemberRole', $member->id, MemberRole::Member->value)
        ->assertHasNoErrors();

    expect($board->members()->whereKey($member->id)->first()->pivot->role)
        ->toBe(MemberRole::Member->value);

    Livewire::test('pages::boards.edit', ['board' => $board])
        ->call('removeMember', $member->id)
        ->assertHasNoErrors();

    expect($board->members()->whereKey($member->id)->exists())->toBeFalse();
});

test('a board cannot lose its last manager', function () {
    $manager = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);

    $board->members()->attach($manager->id, ['role' => MemberRole::Manager->value]);

    $this->actingAs($manager);

    Livewire::test('pages::boards.edit', ['board' => $board])
        ->call('removeMember', $manager->id)
        ->assertHasNoErrors();

    expect($board->members()->whereKey($manager->id)->exists())->toBeTrue();
});

test('board managers can add, edit, reorder and delete workflow columns', function () {
    $manager = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);

    $this->actingAs($manager);

    Livewire::test('pages::boards.edit', ['board' => $board])
        ->set('newColumnName', 'QA Review')
        ->set('newColumnColor', 'purple')
        ->set('newColumnMapsTo', TaskStatus::InProgress->value)
        ->set('newColumnIsCompleted', false)
        ->call('addColumn')
        ->assertHasNoErrors();

    $column = $board->columns()->where('name', 'QA Review')->firstOrFail();

    expect($column->maps_to)->toBe(TaskStatus::InProgress);

    Livewire::test('pages::boards.edit', ['board' => $board])
        ->set('newColumnName', 'QA Review')
        ->set('newColumnColor', 'blue')
        ->set('newColumnMapsTo', TaskStatus::Pending->value)
        ->call('addColumn')
        ->assertHasErrors('newColumnName');

    $first = $board->columns()->first();
    $second = $board->columns()->skip(1)->first();

    Livewire::test('pages::boards.edit', ['board' => $board])
        ->call('moveColumn', $second->id, 'up')
        ->assertHasNoErrors();

    expect($board->columns()->first()->id)->toBe($second->id)
        ->and($board->columns()->skip(1)->first()->id)->toBe($first->id);

    Livewire::test('pages::boards.edit', ['board' => $board])
        ->call('startEditingColumn', $column->id)
        ->set('editingColumnName', 'Quality Review')
        ->set('editingColumnMapsTo', TaskStatus::InProgress->value)
        ->call('saveColumn')
        ->assertHasNoErrors();

    expect($column->fresh()->name)->toBe('Quality Review');

    Livewire::test('pages::boards.edit', ['board' => $board])
        ->call('deleteColumn', $column->id)
        ->assertHasNoErrors();

    expect($board->columns()->whereKey($column->id)->exists())->toBeFalse();
});

test('columns holding tasks cannot be deleted', function () {
    $manager = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);
    $column = $board->columns()->first();

    Task::factory()->create([
        'project_id' => $project->id,
        'board_id' => $board->id,
        'board_column_id' => $column->id,
    ]);

    $this->actingAs($manager);

    Livewire::test('pages::boards.edit', ['board' => $board])
        ->call('deleteColumn', $column->id)
        ->assertHasNoErrors();

    expect($board->columns()->whereKey($column->id)->exists())->toBeTrue();
});

test('a board must keep at least one workflow column', function () {
    $manager = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);

    $columns = $board->columns()->get();

    foreach ($columns->slice(0, -1) as $column) {
        $column->delete();
    }

    $lastColumn = $board->columns()->firstOrFail();

    $this->actingAs($manager);

    Livewire::test('pages::boards.edit', ['board' => $board])
        ->call('deleteColumn', $lastColumn->id)
        ->assertHasNoErrors();

    expect($board->columns()->count())->toBe(1)
        ->and($board->columns()->first()->id)->toBe($lastColumn->id);
});

test('managers can move tasks between workflow columns and followers are notified', function () {
    Notification::fake();

    $manager = User::factory()->create();
    $assignee = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);
    $todo = $board->columns()->where('maps_to', TaskStatus::Pending->value)->firstOrFail();
    $inProgress = $board->columns()->where('maps_to', TaskStatus::InProgress->value)->firstOrFail();

    $task = Task::factory()->create([
        'project_id' => $project->id,
        'board_id' => $board->id,
        'board_column_id' => $todo->id,
        'status' => TaskStatus::Pending,
        'completed_at' => null,
    ]);

    $task->syncAssignees([$assignee->id]);

    $this->actingAs($manager);

    Livewire::test('pages::boards.show', ['board' => $board])
        ->call('moveTask', $task->id, $inProgress->id)
        ->assertHasNoErrors();

    $task->refresh();

    expect($task->status)->toBe(TaskStatus::InProgress)
        ->and($task->board_column_id)->toBe($inProgress->id)
        ->and($task->completed_at)->toBeNull()
        ->and($task->activities()->where('action', 'status_changed')->exists())->toBeTrue();

    Notification::assertSentTo($assignee, TaskFlowNotification::class);
    Notification::assertNotSentTo($manager, TaskFlowNotification::class);
});

test('managers can create tasks directly on a board with priority and assignees', function () {
    Notification::fake();

    $manager = User::factory()->create();
    $assignee = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);
    $column = $board->columns()->where('maps_to', TaskStatus::Pending->value)->firstOrFail();

    $board->business->members()->attach($assignee->id, [
        'role' => BusinessRole::Member->value,
        'is_active' => true,
    ]);

    $this->actingAs($manager);

    Livewire::test('pages::boards.show', ['board' => $board])
        ->set('createColumnId', $column->id)
        ->set('newTitle', 'Ship the release')
        ->set('newPriority', TaskPriority::High->value)
        ->set('newDueDate', now()->addWeek()->toDateString())
        ->set('newAssigneeIds', [$assignee->id])
        ->call('createTask')
        ->assertHasNoErrors();

    $task = Task::query()->where('title', 'Ship the release')->firstOrFail();

    expect($task->business_id)->toBe($board->business_id)
        ->and($task->project_id)->toBe($project->id)
        ->and($task->board_id)->toBe($board->id)
        ->and($task->board_column_id)->toBe($column->id)
        ->and($task->status)->toBe(TaskStatus::Pending)
        ->and($task->priority)->toBe(TaskPriority::High)
        ->and($task->assigned_user_id)->toBe($assignee->id)
        ->and($task->assignees()->whereKey($assignee->id)->exists())->toBeTrue();

    Notification::assertSentTo($assignee, TaskFlowNotification::class);
});

test('managers cannot assign board tasks to users outside the business', function () {
    $manager = User::factory()->create();
    $outsider = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);
    $column = $board->columns()->firstOrFail();

    $this->actingAs($manager);

    Livewire::test('pages::boards.show', ['board' => $board])
        ->set('createColumnId', $column->id)
        ->set('newTitle', 'Unauthorised assignment')
        ->set('newPriority', TaskPriority::Medium->value)
        ->set('newAssigneeIds', [$outsider->id])
        ->call('createTask')
        ->assertHasErrors('newAssigneeIds.0');

    $this->assertDatabaseMissing('tasks', ['title' => 'Unauthorised assignment']);
});

test('managers can complete, archive and restore a board', function () {
    $manager = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);

    $this->actingAs($manager);

    Livewire::test('pages::boards.show', ['board' => $board])
        ->call('completeBoard')
        ->assertHasNoErrors();

    expect($board->fresh()->status)->toBe(BoardStatus::Completed)
        ->and($board->fresh()->completed_at)->not->toBeNull();

    Livewire::test('pages::boards.show', ['board' => $board])
        ->call('archiveBoard')
        ->assertHasNoErrors();

    expect($board->fresh()->status)->toBe(BoardStatus::Archived);

    Livewire::test('pages::boards.show', ['board' => $board])
        ->call('restoreBoard')
        ->assertHasNoErrors();

    expect($board->fresh()->status)->toBe(BoardStatus::Active)
        ->and($board->fresh()->completed_at)->toBeNull();
});

test('board contributors can add sticky notes that are not tied to dates', function () {
    $manager = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);

    $this->actingAs($manager);

    Livewire::test('pages::boards.show', ['board' => $board])
        ->set('tab', 'notes')
        ->set('noteTitle', 'Idea')
        ->set('noteBody', 'Remember to clarify scope.')
        ->set('noteColor', 'mint')
        ->call('addNote')
        ->assertHasNoErrors()
        ->assertSet('noteTitle', '')
        ->assertSet('noteBody', '')
        ->assertSet('tab', 'notes');

    $note = $board->notes()->firstOrFail();

    expect($note->title)->toBe('Idea')
        ->and($note->body)->toBe('Remember to clarify scope.')
        ->and($note->color)->toBe('mint')
        ->and($note->user_id)->toBe($manager->id)
        ->and($note->getAttributes())->not->toHaveKey('due_date');
});

test('users can edit and delete only their own board notes', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);
    $board->members()->attach($other->id, ['role' => MemberRole::Member->value]);

    $note = $board->notes()->create([
        'user_id' => $owner->id,
        'title' => 'Original',
        'body' => 'Original body',
        'color' => 'amber',
    ]);

    $this->actingAs($other);

    expect($other->can('update', $note))->toBeFalse()
        ->and($other->can('delete', $note))->toBeFalse();

    $this->assertDatabaseHas('board_notes', ['id' => $note->id, 'body' => 'Original body']);

    $this->actingAs($owner);

    Livewire::test('pages::boards.show', ['board' => $board])
        ->call('startEditingNote', $note->id)
        ->set('editingNoteTitle', 'Updated')
        ->set('editingNoteBody', 'Updated body')
        ->set('editingNoteColor', 'sky')
        ->call('updateNote')
        ->assertHasNoErrors();

    expect($note->fresh()->title)->toBe('Updated')
        ->and($note->fresh()->body)->toBe('Updated body')
        ->and($note->fresh()->color)->toBe('sky');

    Livewire::test('pages::boards.show', ['board' => $board])
        ->call('deleteNote', $note->id)
        ->assertHasNoErrors();

    $this->assertDatabaseMissing('board_notes', ['id' => $note->id]);
});

test('board viewers cannot add sticky notes', function () {
    $board = Board::factory()->create();
    $viewer = User::factory()->create();

    $board->business->members()->attach($viewer->id, [
        'role' => BusinessRole::Member->value,
        'is_active' => true,
    ]);
    $board->members()->attach($viewer->id, ['role' => MemberRole::Viewer->value]);

    $this->actingAs($viewer);

    Livewire::test('pages::boards.show', ['board' => $board])
        ->set('noteBody', 'Should not save')
        ->call('addNote')
        ->assertForbidden();

    expect($board->notes()->count())->toBe(0);
});
