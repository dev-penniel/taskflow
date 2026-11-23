<?php

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Livewire\Livewire;

test('guests are redirected to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertOk();
});

test('administrator dashboard statistics reflect the database', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $project = Project::factory()->active()->create(['owner_id' => $admin->id]);

    Task::factory()->create(['project_id' => $project->id, 'assigned_user_id' => $member->id, 'status' => TaskStatus::Pending]);
    Task::factory()->inProgress()->create(['project_id' => $project->id, 'assigned_user_id' => $member->id]);
    Task::factory()->completed()->create(['project_id' => $project->id, 'assigned_user_id' => $member->id]);
    Task::factory()->overdue()->create(['project_id' => $project->id, 'assigned_user_id' => $member->id]);

    $this->actingAs($admin);

    $component = Livewire::test('pages::dashboard');
    $stats = $component->instance()->adminStats();

    expect($stats['users'])->toBe(2)
        ->and($stats['active_users'])->toBe(2)
        ->and($stats['projects'])->toBe(1)
        ->and($stats['active_projects'])->toBe(1)
        ->and($stats['tasks'])->toBe(4)
        ->and($stats['pending'])->toBe(2)
        ->and($stats['in_progress'])->toBe(1)
        ->and($stats['completed'])->toBe(1)
        ->and($stats['blocked'])->toBe(0)
        ->and($stats['overdue'])->toBe(1)
        ->and($stats['open'])->toBe(3);

    $component->assertSee('Recent Projects')
        ->assertSee($project->name);
});

test('regular user dashboard statistics only include their own tasks', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $user->id]);

    Task::factory()->create(['project_id' => $project->id, 'assigned_user_id' => $user->id]);
    Task::factory()->inProgress()->create(['project_id' => $project->id, 'assigned_user_id' => $user->id]);
    Task::factory()->overdue()->create(['project_id' => $project->id, 'assigned_user_id' => $user->id]);
    Task::factory()->create(['project_id' => $project->id, 'assigned_user_id' => $other->id]);

    $this->actingAs($user);

    $component = Livewire::test('pages::dashboard');
    $stats = $component->instance()->myStats();

    expect($stats['total'])->toBe(3)
        ->and($stats['pending'])->toBe(2)
        ->and($stats['in_progress'])->toBe(1)
        ->and($stats['overdue'])->toBe(1);

    $component->assertDontSee('Total Users')
        ->assertSee('Upcoming Deadlines');
});
