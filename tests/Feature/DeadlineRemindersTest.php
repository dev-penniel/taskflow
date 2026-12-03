<?php

use App\Enums\TaskStatus;
use App\Models\Board;
use App\Models\DeadlineReminder;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskFlowNotification;
use Illuminate\Support\Facades\Notification;

test('the reminder command notifies upcoming, due and overdue work once', function () {
    Notification::fake();

    $assignee = User::factory()->create();

    Task::factory()->create([
        'assigned_user_id' => $assignee->id,
        'status' => TaskStatus::Pending,
        'due_date' => today()->toDateString(),
    ]);

    Task::factory()->create([
        'assigned_user_id' => $assignee->id,
        'status' => TaskStatus::Pending,
        'due_date' => today()->addDays(2)->toDateString(),
    ]);

    Task::factory()->create([
        'assigned_user_id' => $assignee->id,
        'status' => TaskStatus::Pending,
        'due_date' => today()->subDays(2)->toDateString(),
    ]);

    Task::factory()->completed()->create([
        'assigned_user_id' => $assignee->id,
        'due_date' => today()->subDay()->toDateString(),
    ]);

    Task::factory()->create([
        'assigned_user_id' => $assignee->id,
        'due_date' => today()->addDays(10)->toDateString(),
    ]);

    $this->artisan('taskflow:send-deadline-reminders')->assertSuccessful();

    expect(DeadlineReminder::count())->toBe(3)
        ->and(DeadlineReminder::where('kind', DeadlineReminder::KIND_DUE)->count())->toBe(1)
        ->and(DeadlineReminder::where('kind', DeadlineReminder::KIND_UPCOMING)->count())->toBe(1)
        ->and(DeadlineReminder::where('kind', DeadlineReminder::KIND_OVERDUE)->count())->toBe(1);

    Notification::assertSentToTimes($assignee, TaskFlowNotification::class, 3);

    $this->artisan('taskflow:send-deadline-reminders')->assertSuccessful();

    expect(DeadlineReminder::count())->toBe(3);

    Notification::assertSentToTimes($assignee, TaskFlowNotification::class, 3);
});

test('overdue reminders repeat only after the configured interval', function () {
    Notification::fake();

    $assignee = User::factory()->create();

    Task::factory()->create([
        'assigned_user_id' => $assignee->id,
        'status' => TaskStatus::Pending,
        'due_date' => today()->subDays(2)->toDateString(),
    ]);

    $this->artisan('taskflow:send-deadline-reminders')->assertSuccessful();

    Notification::assertSentToTimes($assignee, TaskFlowNotification::class, 1);

    $this->travel(4)->days();

    $this->artisan('taskflow:send-deadline-reminders')->assertSuccessful();

    expect(DeadlineReminder::count())->toBe(1);

    Notification::assertSentToTimes($assignee, TaskFlowNotification::class, 2);
});

test('completed work stops overdue reminders', function () {
    Notification::fake();

    $assignee = User::factory()->create();

    $task = Task::factory()->create([
        'assigned_user_id' => $assignee->id,
        'status' => TaskStatus::Pending,
        'due_date' => today()->subDays(2)->toDateString(),
    ]);

    $this->artisan('taskflow:send-deadline-reminders')->assertSuccessful();

    $task->update([
        'status' => TaskStatus::Completed,
        'completed_at' => now(),
    ]);

    $this->travel(5)->days();

    $this->artisan('taskflow:send-deadline-reminders')->assertSuccessful();

    Notification::assertSentToTimes($assignee, TaskFlowNotification::class, 1);
});

test('changing a due date clears stale reminder state', function () {
    Notification::fake();

    $assignee = User::factory()->create();

    $task = Task::factory()->create([
        'assigned_user_id' => $assignee->id,
        'status' => TaskStatus::Pending,
        'due_date' => today()->toDateString(),
    ]);

    $this->artisan('taskflow:send-deadline-reminders')->assertSuccessful();

    $task->update(['due_date' => today()->addDays(10)->toDateString()]);

    $this->artisan('taskflow:send-deadline-reminders')->assertSuccessful();

    expect(DeadlineReminder::count())->toBe(1);

    Notification::assertSentToTimes($assignee, TaskFlowNotification::class, 1);

    $task->update(['due_date' => today()->addDays(2)->toDateString()]);

    $this->artisan('taskflow:send-deadline-reminders')->assertSuccessful();

    expect(DeadlineReminder::count())->toBe(2);

    Notification::assertSentToTimes($assignee, TaskFlowNotification::class, 2);
});

test('boards with overdue deadlines send reminders to their members', function () {
    Notification::fake();

    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $board = Board::factory()->overdue()->create(['project_id' => $project->id]);

    $this->artisan('taskflow:send-deadline-reminders')->assertSuccessful();

    expect(DeadlineReminder::query()
        ->where('remindable_type', $board->getMorphClass())
        ->where('remindable_id', $board->id)
        ->where('kind', DeadlineReminder::KIND_OVERDUE)
        ->exists())->toBeTrue();

    Notification::assertSentTo($owner, TaskFlowNotification::class);
});

test('the dry run reports reminders without sending or recording them', function () {
    Notification::fake();

    $assignee = User::factory()->create();

    Task::factory()->create([
        'assigned_user_id' => $assignee->id,
        'status' => TaskStatus::Pending,
        'due_date' => today()->toDateString(),
    ]);

    $this->artisan('taskflow:send-deadline-reminders', ['--dry-run' => true])
        ->assertSuccessful();

    expect(DeadlineReminder::count())->toBe(0);

    Notification::assertNothingSent();
});
