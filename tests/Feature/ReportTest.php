<?php

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Livewire\Livewire;

test('administrators can view task reports', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $admin->id, 'name' => 'Report Project']);

    Task::factory()->create(['project_id' => $project->id, 'assigned_user_id' => $member->id]);
    Task::factory()->completed()->create(['project_id' => $project->id, 'assigned_user_id' => $member->id]);
    Task::factory()->overdue()->create(['project_id' => $project->id, 'assigned_user_id' => $member->id]);

    $this->actingAs($admin);

    $component = Livewire::test('pages::reports.index');

    $summary = $component->instance()->summary();

    expect($summary['total'])->toBe(3)
        ->and($summary['completed'])->toBe(1)
        ->and($summary['overdue'])->toBe(1);

    $component->assertSee('Tasks by Status')
        ->assertSee('Tasks by Project')
        ->assertSee('Tasks by Assigned User')
        ->assertSee('Report Project');
});

test('reports can be filtered by creation date', function () {
    $admin = User::factory()->admin()->create();

    Task::factory()->create(['created_at' => now()->subMonths(2), 'updated_at' => now()->subMonths(2)]);
    Task::factory()->create(['created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($admin);

    $component = Livewire::test('pages::reports.index')
        ->set('from', now()->subWeek()->toDateString())
        ->set('to', now()->toDateString());

    expect($component->instance()->summary()['total'])->toBe(1);
});

test('report status breakdown matches task records', function () {
    $admin = User::factory()->admin()->create();

    Task::factory()->count(2)->create(['status' => TaskStatus::Pending]);
    Task::factory()->completed()->create();
    Task::factory()->blocked()->create();

    $this->actingAs($admin);

    $rows = collect(Livewire::test('pages::reports.index')->instance()->tasksByStatus())
        ->keyBy(fn (array $row) => $row['status']->value);

    expect($rows[TaskStatus::Pending->value]['count'])->toBe(2)
        ->and($rows[TaskStatus::Completed->value]['count'])->toBe(1)
        ->and($rows[TaskStatus::Blocked->value]['count'])->toBe(1)
        ->and($rows[TaskStatus::InProgress->value]['count'])->toBe(0);
});

test('regular users cannot view reports', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('reports.index'))->assertForbidden();
});
