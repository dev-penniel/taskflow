<?php

use App\Enums\BusinessRole;
use App\Enums\MemberRole;
use App\Enums\Permission;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Board;
use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskFlowNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('members can post task comments and only other members are notified', function () {
    Notification::fake();

    $actor = User::factory()->create();
    $teammate = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $actor->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'assigned_user_id' => $actor->id,
    ]);

    $task->syncAssignees([$actor->id, $teammate->id]);

    $this->actingAs($actor);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->set('body', 'Looks good to me.')
        ->call('addComment')
        ->assertHasNoErrors();

    expect($task->comments()->count())->toBe(1)
        ->and($task->comments()->first()->user_id)->toBe($actor->id)
        ->and($task->activities()->where('action', 'commented')->count())->toBe(1);

    Notification::assertSentTo($teammate, TaskFlowNotification::class);
    Notification::assertNotSentTo($actor, TaskFlowNotification::class);
});

test('comment authors can edit and delete their own comments', function () {
    $author = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $author->id]);
    $task = Task::factory()->create(['project_id' => $project->id]);

    $comment = Comment::factory()->create([
        'commentable_type' => Task::class,
        'commentable_id' => $task->id,
        'user_id' => $author->id,
        'body' => 'Original body',
    ]);

    $this->actingAs($author);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->call('startEditing', $comment->id)
        ->set('editingBody', 'Updated body')
        ->call('updateComment')
        ->assertHasNoErrors();

    expect($comment->fresh()->body)->toBe('Updated body')
        ->and($comment->fresh()->edited_at)->not->toBeNull();

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->call('deleteComment', $comment->id)
        ->assertHasNoErrors();

    $this->assertDatabaseMissing('comments', ['id' => $comment->id]);
});

test('members cannot edit comments written by someone else', function () {
    $author = User::factory()->create();
    $member = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $author->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'assigned_user_id' => $member->id,
    ]);

    $comment = Comment::factory()->create([
        'commentable_type' => Task::class,
        'commentable_id' => $task->id,
        'user_id' => $author->id,
    ]);

    $this->actingAs($member);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->call('startEditing', $comment->id)
        ->assertStatus(403);
});

test('users cannot delete comments written by someone else', function () {
    $author = User::factory()->create();
    $member = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $author->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'assigned_user_id' => $member->id,
    ]);

    $comment = Comment::factory()->create([
        'commentable_type' => Task::class,
        'commentable_id' => $task->id,
        'user_id' => $author->id,
    ]);

    $this->actingAs($member);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->call('deleteComment', $comment->id)
        ->assertStatus(403);

    $this->assertDatabaseHas('comments', ['id' => $comment->id]);
});

test('project managers cannot edit or delete another users comment', function () {
    $author = User::factory()->create();
    $manager = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $manager->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'assigned_user_id' => $author->id,
    ]);

    $comment = Comment::factory()->create([
        'commentable_type' => Task::class,
        'commentable_id' => $task->id,
        'user_id' => $author->id,
        'body' => 'Original body',
    ]);

    $this->actingAs($manager);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->call('startEditing', $comment->id)
        ->assertStatus(403);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->call('deleteComment', $comment->id)
        ->assertStatus(403);

    expect($comment->fresh()->body)->toBe('Original body');
});

test('users can reply to another users comment by prefilling the composer', function () {
    $author = User::factory()->create(['name' => 'Alice Author']);
    $member = User::factory()->create(['name' => 'Bob Member']);
    $project = Project::factory()->create(['owner_id' => $author->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'assigned_user_id' => $member->id,
    ]);

    $comment = Comment::factory()->create([
        'commentable_type' => Task::class,
        'commentable_id' => $task->id,
        'user_id' => $author->id,
        'body' => 'Original body',
    ]);

    $this->actingAs($member);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->call('replyToComment', $comment->id)
        ->assertSet('body', '@Alice Author ')
        ->assertDispatched('focus-comment-composer');
});

test('board comments notify board members and record activity', function () {
    Notification::fake();

    $owner = User::factory()->create();
    $member = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);

    $board->business->members()->attach($member->id, [
        'role' => BusinessRole::Member->value,
        'is_active' => true,
    ]);

    $board->members()->attach($member->id, ['role' => 'member']);

    $this->actingAs($owner);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'board', 'subjectId' => $board->id])
        ->set('body', 'Kick-off notes are ready.')
        ->call('addComment')
        ->assertHasNoErrors();

    expect($board->comments()->count())->toBe(1)
        ->and($board->activities()->where('action', 'commented')->exists())->toBeTrue();

    Notification::assertSentTo($member, TaskFlowNotification::class);
    Notification::assertNotSentTo($owner, TaskFlowNotification::class);
});

test('members can upload attachments and authorised users can download them', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $task = Task::factory()->create(['project_id' => $project->id]);

    $this->actingAs($owner);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->set('files', [UploadedFile::fake()->create('brief.pdf', 120, 'application/pdf')])
        ->call('uploadAttachments')
        ->assertHasNoErrors();

    $attachment = $task->attachments()->firstOrFail();

    expect($attachment->original_name)->toBe('brief.pdf')
        ->and($attachment->user_id)->toBe($owner->id)
        ->and($attachment->mime_type)->not->toBeNull()
        ->and($task->activities()->where('action', 'attachment_uploaded')->exists())->toBeTrue();

    Storage::disk('local')->assertExists($attachment->path);

    $this->get(route('attachments.download', $attachment))
        ->assertOk()
        ->assertDownload('brief.pdf');

    $this->get(route('attachments.preview', $attachment))
        ->assertOk();

    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->get(route('attachments.download', $attachment))
        ->assertForbidden();
});

test('attachments reject unsupported file types', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $task = Task::factory()->create(['project_id' => $project->id]);

    $this->actingAs($owner);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->set('files', [UploadedFile::fake()->create('malware.exe', 10, 'application/x-msdownload')])
        ->call('uploadAttachments')
        ->assertHasErrors('files.0');

    expect($task->attachments()->count())->toBe(0);
});

test('deleting a task removes its collaboration records and files', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $task = Task::factory()->create(['project_id' => $project->id]);

    $comment = Comment::factory()->create([
        'commentable_type' => Task::class,
        'commentable_id' => $task->id,
        'user_id' => $owner->id,
    ]);

    $activity = $task->activities()->create([
        'user_id' => $owner->id,
        'action' => 'commented',
        'description' => 'A comment was posted.',
    ]);

    $path = 'attachments/test/file.pdf';
    Storage::disk('local')->put($path, 'contents');

    $attachment = $task->attachments()->create([
        'user_id' => $owner->id,
        'disk' => 'local',
        'path' => $path,
        'original_name' => 'file.pdf',
        'mime_type' => 'application/pdf',
        'size' => 8,
    ]);

    $task->delete();

    $this->assertDatabaseMissing('comments', ['id' => $comment->id]);
    $this->assertDatabaseMissing('activities', ['id' => $activity->id]);
    $this->assertDatabaseMissing('attachments', ['id' => $attachment->id]);
    Storage::disk('local')->assertMissing($path);
});

test('attachment authors and managers can delete files', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $task = Task::factory()->create(['project_id' => $project->id]);

    $this->actingAs($owner);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->set('files', [UploadedFile::fake()->create('draft.txt', 1, 'text/plain')])
        ->call('uploadAttachments')
        ->assertHasNoErrors();

    $attachment = $task->attachments()->firstOrFail();
    $path = $attachment->path;

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->call('deleteAttachment', $attachment->id)
        ->assertHasNoErrors();

    $this->assertDatabaseMissing('attachments', ['id' => $attachment->id]);
    Storage::disk('local')->assertMissing($path);
});

test('comment mentions notify selected teammates directly', function () {
    Notification::fake();

    $author = User::factory()->create();
    $mentioned = User::factory()->create(['name' => 'Jane Doe']);
    $other = User::factory()->create(['name' => 'Sam Smith']);
    $project = Project::factory()->create(['owner_id' => $author->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'assigned_user_id' => $author->id,
    ]);

    $task->syncAssignees([$author->id, $mentioned->id, $other->id]);

    $this->actingAs($author);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->set('body', 'Please review the latest draft.')
        ->set('mention_ids', [(string) $mentioned->id])
        ->call('addComment')
        ->assertHasNoErrors();

    $comment = $task->comments()->firstOrFail();

    expect($comment->mentioned_user_ids)->toContain($mentioned->id);

    Notification::assertSentTo(
        $mentioned,
        TaskFlowNotification::class,
        fn (TaskFlowNotification $notification) => $notification->payload['category'] === 'mentions',
    );
    Notification::assertSentTo(
        $other,
        TaskFlowNotification::class,
        fn (TaskFlowNotification $notification) => $notification->payload['category'] === 'task_comments',
    );
    Notification::assertSentToTimes($mentioned, TaskFlowNotification::class, 1);
    Notification::assertNotSentTo($author, TaskFlowNotification::class);
});

test('typing a teammates name with @ mentions them', function () {
    Notification::fake();

    $author = User::factory()->create();
    $mentioned = User::factory()->create(['name' => 'Jane Doe']);
    $project = Project::factory()->create(['owner_id' => $author->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'assigned_user_id' => $author->id,
    ]);

    $task->syncAssignees([$author->id, $mentioned->id]);

    $this->actingAs($author);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->set('body', 'Hi @Jane Doe, can you take a look?')
        ->call('addComment')
        ->assertHasNoErrors();

    expect($task->comments()->firstOrFail()->mentioned_user_ids)->toContain($mentioned->id);

    Notification::assertSentTo(
        $mentioned,
        TaskFlowNotification::class,
        fn (TaskFlowNotification $notification) => $notification->payload['category'] === 'mentions',
    );
});

test('board comment mentions notify the mentioned teammate', function () {
    Notification::fake();

    $owner = User::factory()->create();
    $mentioned = User::factory()->create(['name' => 'Priya Patel']);
    $other = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $board = Board::factory()->create(['project_id' => $project->id]);

    foreach ([$mentioned, $other] as $member) {
        $board->business->members()->attach($member->id, [
            'role' => BusinessRole::Member->value,
            'is_active' => true,
        ]);

        $board->members()->attach($member->id, ['role' => 'member']);
    }

    $this->actingAs($owner);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'board', 'subjectId' => $board->id])
        ->set('body', 'Design review notes are ready.')
        ->set('mention_ids', [(string) $mentioned->id])
        ->call('addComment')
        ->assertHasNoErrors();

    Notification::assertSentTo(
        $mentioned,
        TaskFlowNotification::class,
        fn (TaskFlowNotification $notification) => $notification->payload['category'] === 'mentions',
    );
    Notification::assertSentTo(
        $other,
        TaskFlowNotification::class,
        fn (TaskFlowNotification $notification) => $notification->payload['category'] === 'board_comments',
    );
    Notification::assertSentToTimes($mentioned, TaskFlowNotification::class, 1);
});

test('comments reject mentions for users without access to the subject', function () {
    $author = User::factory()->create();
    $outsider = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $author->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'assigned_user_id' => $author->id,
    ]);

    $this->actingAs($author);

    Livewire::test('pages::collaboration.feed', ['subjectType' => 'task', 'subjectId' => $task->id])
        ->set('body', 'Looping in someone new.')
        ->set('mention_ids', [(string) $outsider->id])
        ->call('addComment')
        ->assertHasErrors('mention_ids');

    expect($task->comments()->count())->toBe(0);
});

test('tasks can be created with attachments from the create form', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);

    $this->actingAs($owner);

    Livewire::test('pages::tasks.create')
        ->set('title', 'Task with brief')
        ->set('project_id', (string) $project->id)
        ->set('assigned_user_id', (string) $owner->id)
        ->set('status', TaskStatus::Pending->value)
        ->set('priority', TaskPriority::Medium->value)
        ->set('files', [
            UploadedFile::fake()->create('brief.pdf', 120, 'application/pdf'),
            UploadedFile::fake()->create('mockup.png', 80, 'image/png'),
        ])
        ->call('save')
        ->assertHasNoErrors();

    $task = Task::query()->where('title', 'Task with brief')->firstOrFail();

    expect($task->attachments()->count())->toBe(2)
        ->and($task->activities()->where('action', 'attachment_uploaded')->count())->toBe(2);

    foreach ($task->attachments as $attachment) {
        Storage::disk('local')->assertExists($attachment->path);
    }
});

test('task creators without upload permission cannot attach files', function () {
    Storage::fake('local');

    $user = User::factory()->create(['permissions' => [Permission::CreateTasks->value]]);
    $project = Project::factory()->create();

    $project->business->members()->attach($user->id, [
        'role' => BusinessRole::Viewer->value,
        'is_active' => true,
    ]);
    $project->members()->attach($user->id, ['role' => MemberRole::Viewer->value]);

    $this->actingAs($user);

    Livewire::test('pages::tasks.create')
        ->set('title', 'Unauthorised attachment')
        ->set('project_id', (string) $project->id)
        ->set('assigned_user_id', (string) $user->id)
        ->set('status', TaskStatus::Pending->value)
        ->set('files', [UploadedFile::fake()->create('brief.pdf', 120, 'application/pdf')])
        ->call('save')
        ->assertHasErrors('files');

    expect(Task::where('title', 'Unauthorised attachment')->exists())->toBeFalse();
});

test('task edit pages can add and remove attachments', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'assigned_user_id' => $owner->id,
    ]);

    $this->actingAs($owner);

    Livewire::test('pages::tasks.edit', ['task' => $task])
        ->set('files', [UploadedFile::fake()->create('notes.txt', 2, 'text/plain')])
        ->call('save')
        ->assertHasNoErrors();

    $attachment = $task->attachments()->firstOrFail();
    $path = $attachment->path;

    Storage::disk('local')->assertExists($path);

    Livewire::test('pages::tasks.edit', ['task' => $task])
        ->call('deleteAttachment', $attachment->id)
        ->assertHasNoErrors();

    $this->assertDatabaseMissing('attachments', ['id' => $attachment->id]);
    Storage::disk('local')->assertMissing($path);
});
