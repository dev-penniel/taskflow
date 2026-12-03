<?php

use App\Enums\NotificationCategory;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskFlowMailNotification;
use App\Notifications\TaskFlowNotification;
use App\Services\NotificationDispatcher;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('users can mark their notifications as read and unread', function () {
    $user = User::factory()->create();

    $user->notify(new TaskFlowNotification([
        'title' => 'New comment',
        'body' => 'Someone commented.',
        'category' => NotificationCategory::TaskComments->value,
    ]));

    $notification = $user->notifications()->firstOrFail();

    $this->actingAs($user);

    Livewire::test('pages::notifications.index')
        ->call('markAsRead', $notification->id);

    expect($notification->fresh()->read_at)->not->toBeNull();

    Livewire::test('pages::notifications.index')
        ->call('markAsUnread', $notification->id);

    expect($notification->fresh()->read_at)->toBeNull();
});

test('marking all notifications as read only affects the current user', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $user->notify(new TaskFlowNotification(['title' => 'One', 'body' => 'First.', 'category' => 'task_comments']));
    $user->notify(new TaskFlowNotification(['title' => 'Two', 'body' => 'Second.', 'category' => 'overdue']));
    $other->notify(new TaskFlowNotification(['title' => 'Three', 'body' => 'Third.', 'category' => 'overdue']));

    $this->actingAs($user);

    Livewire::test('pages::notifications.index')
        ->call('markAllAsRead')
        ->assertHasNoErrors();

    expect($user->unreadNotifications()->count())->toBe(0)
        ->and($other->unreadNotifications()->count())->toBe(1);
});

test('users cannot interact with notifications belonging to someone else', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $other->notify(new TaskFlowNotification(['title' => 'Private', 'body' => 'For another user.', 'category' => 'overdue']));

    $notification = $other->notifications()->firstOrFail();

    $this->actingAs($user);

    Livewire::test('pages::notifications.index')
        ->call('markAsRead', $notification->id)
        ->assertStatus(404);

    expect($notification->fresh()->read_at)->toBeNull();
});

test('the notification centre can filter by unread state and category', function () {
    $user = User::factory()->create();

    $user->notify(new TaskFlowNotification([
        'title' => 'Unread comment',
        'body' => 'An unread task comment.',
        'category' => NotificationCategory::TaskComments->value,
    ]));

    $user->notify(new TaskFlowNotification([
        'title' => 'Read comment',
        'body' => 'An already read comment.',
        'category' => NotificationCategory::TaskComments->value,
    ]));

    $user->notify(new TaskFlowNotification([
        'title' => 'Overdue alert',
        'body' => 'An overdue task.',
        'category' => NotificationCategory::Overdue->value,
    ]));

    $user->notifications()
        ->where('data->title', 'Read comment')
        ->update(['read_at' => now()]);

    $this->actingAs($user);

    Livewire::test('pages::notifications.index')
        ->assertSee('Unread comment')
        ->assertSee('Read comment')
        ->assertSee('Overdue alert')
        ->set('unreadOnly', true)
        ->assertSee('Unread comment')
        ->assertSee('Overdue alert')
        ->assertDontSee('Read comment')
        ->set('unreadOnly', false)
        ->set('category', NotificationCategory::Overdue->value)
        ->assertSee('Overdue alert')
        ->assertDontSee('Unread comment')
        ->call('clearFilters')
        ->assertSee('Read comment');
});

test('users can save their notification preferences', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.notifications')
        ->set('preferences.email_task_comments', false)
        ->set('preferences.email_overdue', false)
        ->call('save')
        ->assertHasNoErrors();

    $preferences = $user->fresh()->notificationPreferences();

    expect($preferences['email_task_comments'])->toBeFalse()
        ->and($preferences['email_overdue'])->toBeFalse()
        ->and($preferences['email_assignments'])->toBeTrue();
});

test('the dispatcher respects email preferences while still sending database notifications', function () {
    Notification::fake();

    $user = User::factory()->create([
        'notification_preferences' => ['email_task_comments' => false],
    ]);

    app(NotificationDispatcher::class)->send(
        [$user],
        NotificationCategory::TaskComments,
        ['title' => 'Comment', 'body' => 'Body.', 'url' => route('dashboard')],
    );

    Notification::assertSentTo($user, TaskFlowNotification::class);
    Notification::assertNotSentTo($user, TaskFlowMailNotification::class);
});

test('deadline emails can be disabled at the system level', function () {
    Notification::fake();

    config(['taskflow.reminders.email_enabled' => false]);

    $user = User::factory()->create();
    $task = Task::factory()->create([
        'assigned_user_id' => $user->id,
        'due_date' => today()->toDateString(),
    ]);

    app(NotificationDispatcher::class)->deadline($task, 'due');

    Notification::assertSentTo($user, TaskFlowNotification::class);
    Notification::assertNotSentTo($user, TaskFlowMailNotification::class);
});

test('the dispatcher never notifies the acting user', function () {
    Notification::fake();

    $actor = User::factory()->create();
    $recipient = User::factory()->create();

    $count = app(NotificationDispatcher::class)->send(
        [$actor, $recipient],
        NotificationCategory::Assignments,
        ['title' => 'Assigned', 'body' => 'Body.', 'url' => route('dashboard')],
        $actor,
    );

    expect($count)->toBe(1);

    Notification::assertNotSentTo($actor, TaskFlowNotification::class);
    Notification::assertSentTo($recipient, TaskFlowNotification::class);
});
