<?php

use App\Enums\BusinessRole;
use App\Enums\MemberRole;
use App\Enums\Permission;
use App\Models\Attachment;
use App\Models\Board;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\LearningSettings;
use Livewire\Livewire;

test('viewers do not see management controls on work lists', function () {
    [$viewer, $project, $board] = makeReadOnlyWorkspace();

    $this->actingAs($viewer);

    Livewire::test('pages::projects.index')
        ->assertDontSee('New Project')
        ->assertDontSee(route('projects.edit', $project));

    Livewire::test('pages::boards.index')
        ->assertDontSee('New Board')
        ->assertDontSee(route('boards.create'))
        ->assertDontSee(route('boards.edit', $board));

    Livewire::test('pages::tasks.index')
        ->assertDontSee('New Task')
        ->assertSeeHtml('draggable="false"')
        ->assertDontSeeHtml('draggable="true"');

    Livewire::test('pages::boards.show', ['board' => $board])
        ->assertDontSee(route('boards.edit', $board))
        ->assertDontSee('Create Task')
        ->assertDontSeeHtml('board-task-create');
});

test('viewers cannot reach management routes for visible work', function () {
    [$viewer, $project, $board, $task] = makeReadOnlyWorkspace();

    $this->actingAs($viewer);

    $this->get(route('projects.create'))->assertForbidden();
    $this->get(route('projects.edit', $project))->assertForbidden();
    $this->get(route('boards.create'))->assertForbidden();
    $this->get(route('boards.edit', $board))->assertForbidden();
    $this->get(route('tasks.create'))->assertForbidden();
    $this->get(route('tasks.edit', $task))->assertForbidden();
});

test('managers see the controls they are allowed to use', function () {
    $manager = User::factory()->create();
    $project = Project::factory()->create();
    $project->business->members()->attach($manager->id, [
        'role' => BusinessRole::ProjectManager->value,
        'is_active' => true,
    ]);
    $project->members()->attach($manager->id, ['role' => MemberRole::Manager->value]);

    $board = Board::factory()->create(['project_id' => $project->id]);
    $board->members()->attach($manager->id, ['role' => MemberRole::Manager->value]);

    $this->actingAs($manager);

    Livewire::test('pages::projects.index')->assertSee('New Project');
    Livewire::test('pages::boards.index')->assertSee('New Board');
    Livewire::test('pages::tasks.index')->assertSee('New Task');

    Livewire::test('pages::boards.show', ['board' => $board])
        ->assertSee(route('boards.edit', $board))
        ->assertSee('Create Task')
        ->assertSeeHtml('board-task-create');
});

test('help centre links disappear when the knowledge base is disabled', function () {
    LearningSettings::update(
        knowledgeBaseEnabled: false,
        tutorialsEnabled: true,
        autoIntroduceTutorials: true,
    );

    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.tutorials')
        ->assertDontSee('Help Centre')
        ->assertDontSee(route('help.index'));

    $this->get(route('help.index'))->assertNotFound();
});

test('learning managers can still open the help centre when it is disabled', function () {
    LearningSettings::update(
        knowledgeBaseEnabled: false,
        tutorialsEnabled: true,
        autoIntroduceTutorials: true,
    );

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    Livewire::test('pages::settings.tutorials')->assertSee('Help Centre');

    $this->get(route('help.index'))->assertOk();
});

test('viewers do not see business management controls', function () {
    [$viewer, $project] = makeReadOnlyWorkspace();
    $business = $project->business;

    $this->actingAs($viewer);

    Livewire::test('pages::businesses.index')
        ->assertSee($business->name)
        ->assertDontSee('New Business')
        ->assertDontSee(route('businesses.create'))
        ->assertDontSee(route('businesses.edit', $business));

    $this->get(route('businesses.create'))->assertForbidden();
    $this->get(route('businesses.edit', $business))->assertForbidden();
});

test('task editors without upload permission do not see attachment controls', function () {
    [$editor, , , $task] = makeReadOnlyWorkspace();

    $editor->update(['permissions' => [Permission::ManageTasks->value]]);

    Attachment::factory()->create([
        'attachable_type' => Task::class,
        'attachable_id' => $task->id,
        'user_id' => User::factory()->create()->id,
    ]);

    $this->actingAs($editor);

    Livewire::test('pages::tasks.edit', ['task' => $task])
        ->assertDontSeeHtml('type="file"')
        ->assertDontSeeHtml('wire:click="deleteAttachment');
});

test('task creators without upload permission do not see attachment controls', function () {
    [$creator, $project] = makeReadOnlyWorkspace();

    $creator->update(['permissions' => [Permission::CreateTasks->value]]);

    $this->actingAs($creator);

    Livewire::test('pages::tasks.create')
        ->set('project_id', (string) $project->id)
        ->assertDontSeeHtml('type="file"');

    $creator->update(['permissions' => [
        Permission::CreateTasks->value,
        Permission::UploadAttachments->value,
    ]]);

    Livewire::test('pages::tasks.create')
        ->set('project_id', (string) $project->id)
        ->assertSeeHtml('type="file"');
});

test('viewers do not see contributor tips or management navigation', function () {
    [$viewer] = makeReadOnlyWorkspace();

    $this->actingAs($viewer);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Flow tip')
        ->assertDontSee(route('users.index'))
        ->assertDontSee(route('reports.index'));
});

/**
 * Create a business and project viewer with read access to one board and task.
 *
 * @return array{0: User, 1: Project, 2: Board, 3: Task}
 */
function makeReadOnlyWorkspace(): array
{
    $viewer = User::factory()->create();
    $project = Project::factory()->create();

    $project->business->members()->attach($viewer->id, [
        'role' => BusinessRole::Viewer->value,
        'is_active' => true,
    ]);

    $project->members()->attach($viewer->id, ['role' => MemberRole::Viewer->value]);

    $board = Board::factory()->create(['project_id' => $project->id]);
    $board->members()->attach($viewer->id, ['role' => MemberRole::Viewer->value]);

    $task = Task::factory()->create([
        'project_id' => $project->id,
        'board_id' => $board->id,
        'assigned_user_id' => User::factory()->create()->id,
    ]);

    return [$viewer, $project, $board, $task];
}
