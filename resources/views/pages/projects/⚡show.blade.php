<?php

use App\Enums\MemberRole;
use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\NotificationDispatcher;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Project')] class extends Component
{
    public Project $project;

    public string $member_id = '';

    public string $member_role = 'member';

    public function mount(Project $project): void
    {
        Gate::authorize('view', $project);

        $this->project = $project->load(['business', 'owner', 'members']);
    }

    /**
     * Get the boards in the project.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, \App\Models\Board>
     */
    #[Computed]
    public function boards()
    {
        return $this->project->boards()
            ->withCount([
                'tasks',
                'tasks as completed_tasks_count' => fn ($query) => $query->where('status', TaskStatus::Completed->value),
            ])
            ->orderBy('name')
            ->get();
    }

    /**
     * Get the project task statistics.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        $tasks = $this->project->tasks();

        return [
            'total' => (clone $tasks)->count(),
            'completed' => (clone $tasks)->where('status', TaskStatus::Completed)->count(),
            'overdue' => (clone $tasks)->overdue()->count(),
        ];
    }

    /**
     * Get the most recent project tasks.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, \App\Models\Task>
     */
    #[Computed]
    public function recentTasks()
    {
        return $this->project->tasks()
            ->with(['board', 'assignees'])
            ->latest()
            ->take(8)
            ->get();
    }

    /**
     * Get active business members who can join the project.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function availableUsers()
    {
        return $this->project->business
            ? $this->project->business->members()
                ->where('users.is_active', true)
                ->where('business_user.is_active', true)
                ->whereNotIn('users.id', $this->project->members->pluck('id'))
                ->orderBy('name')
                ->get()
            : User::query()->whereRaw('1 = 0')->get();
    }

    public function addMember(): void
    {
        Gate::authorize('manageMembers', $this->project);

        $validated = $this->validate([
            'member_id' => [
                'required',
                'integer',
                Rule::exists('business_user', 'user_id')->where('business_id', $this->project->business_id),
                Rule::notIn($this->project->members->pluck('id')->all()),
            ],
            'member_role' => ['required', Rule::enum(MemberRole::class)],
        ]);

        $this->project->members()->attach($validated['member_id'], ['role' => $validated['member_role']]);

        $member = User::query()->find((int) $validated['member_id']);

        if ($member !== null && ! $member->is(auth()->user())) {
            app(NotificationDispatcher::class)->projectMemberAdded($this->project, auth()->user(), $member);
        }

        $this->reset('member_id', 'member_role');
        $this->member_role = MemberRole::Member->value;
        $this->project->load('members');
        unset($this->availableUsers);

        Flux::toast(variant: 'success', text: __('Project member added.'));
    }

    public function updateMemberRole(int $userId, string $role): void
    {
        Gate::authorize('manageMembers', $this->project);

        $validated = validator(
            ['role' => $role],
            ['role' => ['required', Rule::enum(MemberRole::class)]],
        )->validate();

        $this->project->members()->updateExistingPivot($userId, ['role' => $validated['role']]);
        $this->project->load('members');

        Flux::toast(variant: 'success', text: __('Project role updated.'));
    }

    public function removeMember(int $userId): void
    {
        Gate::authorize('manageMembers', $this->project);

        if ($userId === $this->project->owner_id) {
            Flux::toast(variant: 'danger', text: __('The project owner cannot be removed.'));

            return;
        }

        $this->project->members()->detach($userId);
        $this->project->load('members');
        unset($this->availableUsers);

        Flux::toast(variant: 'success', text: __('Project member removed.'));
    }

    public function completeProject(): void
    {
        Gate::authorize('update', $this->project);

        $this->project->update([
            'status' => ProjectStatus::Completed,
            'completed_at' => now(),
        ]);

        Flux::toast(variant: 'success', text: __('Project marked as completed.'));
    }

    public function reopenProject(): void
    {
        Gate::authorize('update', $this->project);

        $this->project->update([
            'status' => ProjectStatus::Active,
            'completed_at' => null,
        ]);

        Flux::toast(variant: 'success', text: __('Project reopened.'));
    }

    public function archiveProject(): void
    {
        Gate::authorize('archive', $this->project);

        $this->project->update(['archived_at' => now()]);

        Flux::toast(variant: 'success', text: __('Project archived.'));
    }

    public function restoreProject(): void
    {
        Gate::authorize('archive', $this->project);

        $this->project->update(['archived_at' => null]);

        Flux::toast(variant: 'success', text: __('Project restored.'));
    }
}; ?>

@php($progress = $this->stats['total'] > 0 ? (int) round(($this->stats['completed'] / $this->stats['total']) * 100) : 0)

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <x-status-badge :status="$project->status" />

                @if ($project->isArchived())
                    <flux:badge color="zinc" size="sm">{{ __('Archived') }}</flux:badge>
                @endif

                @if ($project->isOverdue())
                    <flux:badge color="red" size="sm">{{ __('Overdue') }}</flux:badge>
                @endif
            </div>

            <h1 class="mt-3 text-2xl font-semibold tracking-tight text-zinc-900 dark:text-white">{{ $project->name }}</h1>

            <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                <span>{{ $project->business?->name ?? __('No business') }}</span>
                <span class="text-zinc-300 dark:text-zinc-600">/</span>
                <span class="inline-flex items-center gap-1.5">
                    <flux:avatar :initials="$project->owner->initials()" size="xs" />
                    {{ $project->owner->name }}
                </span>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @can('update', $project)
                <flux:button :href="route('projects.edit', $project)" variant="primary" size="sm" icon="pencil" wire:navigate>
                    {{ __('Edit Project') }}
                </flux:button>
            @endcan

            @can('create', \App\Models\Board::class)
                <flux:button :href="route('boards.create', ['project' => $project->id])" variant="ghost" size="sm" icon="plus" wire:navigate>
                    {{ __('New Board') }}
                </flux:button>
            @endcan
        </div>
    </div>

    @if ($project->description)
        <p class="max-w-3xl text-sm leading-6 text-zinc-600 dark:text-zinc-300">{{ $project->description }}</p>
    @endif

    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-stat-card :label="__('Progress')" :value="$progress.'%'" icon="chart-bar" tone="brand">
            <x-slot:footer>{{ __(':completed of :total tasks', ['completed' => $this->stats['completed'], 'total' => $this->stats['total']]) }}</x-slot:footer>
        </x-stat-card>

        <x-stat-card :label="__('Boards')" :value="$this->boards->count()" icon="view-columns" tone="purple">
            <x-slot:footer>{{ __('Active workflow boards') }}</x-slot:footer>
        </x-stat-card>

        <x-stat-card :label="__('Members')" :value="$project->members->count()" icon="users" tone="mint">
            <x-slot:footer>{{ __('People with access') }}</x-slot:footer>
        </x-stat-card>

        <x-stat-card :label="__('Overdue')" :value="$this->stats['overdue']" icon="exclamation-triangle" tone="red">
            <x-slot:footer>{{ __('Tasks past due') }}</x-slot:footer>
        </x-stat-card>
    </div>

    <section class="tf-panel">
        <div class="tf-panel-header">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile-brand size-9">
                    <flux:icon name="view-columns" variant="micro" class="size-4.5" />
                </span>
                <div>
                    <flux:heading size="sm" level="2">{{ __('Boards') }}</flux:heading>
                    <flux:text class="text-sm">{{ trans_choice(':count board|:count boards', $this->boards->count()) }}</flux:text>
                </div>
            </div>

            <div class="flex items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                <span class="inline-flex items-center gap-1.5">
                    <flux:icon name="play" variant="micro" class="size-3.5" />
                    {{ $project->start_date->format('M j, Y') }}
                </span>
                <span class="text-zinc-300 dark:text-zinc-600">&rarr;</span>
                <span @class([
                    'inline-flex items-center gap-1.5',
                    'font-semibold text-red-600 dark:text-red-400' => $project->isOverdue(),
                ])>
                    <flux:icon name="flag" variant="micro" class="size-3.5" />
                    {{ $project->due_date->format('M j, Y') }}
                </span>
            </div>
        </div>

        @if ($this->boards->isEmpty())
            <div class="p-5">
                <x-empty-state
                    icon="view-columns"
                    :heading="__('No boards yet')"
                    :description="__('Create a board to organize this project into workflow columns.')"
                >
                    @can('create', \App\Models\Board::class)
                        <x-slot:action>
                            <flux:button :href="route('boards.create', ['project' => $project->id])" variant="primary" size="sm" icon="plus" wire:navigate>
                                {{ __('Create Board') }}
                            </flux:button>
                        </x-slot:action>
                    @endcan
                </x-empty-state>
            </div>
        @else
            <div class="grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($this->boards as $board)
                    @php($boardProgress = $board->tasks_count > 0 ? (int) round(($board->completed_tasks_count / $board->tasks_count) * 100) : 0)

                    <a
                        href="{{ route('boards.show', $board) }}"
                        wire:navigate
                        wire:key="project-board-{{ $board->id }}"
                        class="group rounded-2xl border border-zinc-200/80 bg-white p-4 transition hover:-translate-y-0.5 hover:border-brand-200 hover:shadow-md dark:border-white/10 dark:bg-zinc-900 dark:hover:border-brand-500/30"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <span class="tf-icon-tile-mint size-9">
                                <flux:icon name="view-columns" variant="micro" class="size-4.5" />
                            </span>
                            <flux:badge :color="$board->status->color()" size="sm">{{ $board->status->label() }}</flux:badge>
                        </div>

                        <p class="mt-3 truncate text-sm font-semibold text-zinc-900 group-hover:text-brand-600 dark:text-white dark:group-hover:text-brand-300">
                            {{ $board->name }}
                        </p>

                        <p class="mt-1 text-xs text-zinc-400 dark:text-zinc-500">
                            {{ trans_choice(':count task|:count tasks', $board->tasks_count) }}
                        </p>

                        <div class="mt-3 flex items-center gap-2">
                            <div class="tf-progress flex-1">
                                <div style="width: {{ $boardProgress }}%"></div>
                            </div>
                            <span class="text-xs font-semibold text-zinc-500 dark:text-zinc-400">{{ $boardProgress }}%</span>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    <div class="grid gap-6 xl:grid-cols-2">
        <section class="tf-panel">
            <div class="tf-panel-header">
                <div class="flex items-center gap-3">
                    <span class="tf-icon-tile size-9">
                        <flux:icon name="users" variant="micro" class="size-4.5" />
                    </span>
                    <div>
                        <flux:heading size="sm" level="2">{{ __('Members') }}</flux:heading>
                        <flux:text class="text-sm">{{ trans_choice(':count member|:count members', $project->members->count()) }}</flux:text>
                    </div>
                </div>
            </div>

            <div class="tf-panel-body space-y-4">
                @can('manageMembers', $project)
                    <form wire:submit="addMember" class="grid gap-2 rounded-2xl border border-dashed border-brand-200 bg-brand-50/40 p-3 sm:grid-cols-[1fr_auto_auto] dark:border-brand-500/20 dark:bg-brand-500/5">
                        <flux:select wire:model="member_id" :label="__('Member')" required>
                            <flux:select.option value="">{{ __('Select a person') }}</flux:select.option>
                            @foreach ($this->availableUsers as $user)
                                <flux:select.option :value="$user->id">{{ $user->name }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:select wire:model="member_role" :label="__('Role')" required>
                            @foreach (MemberRole::cases() as $role)
                                <flux:select.option :value="$role->value">{{ $role->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <div class="flex items-end">
                            <flux:button type="submit" variant="primary" icon="user-plus">{{ __('Add') }}</flux:button>
                        </div>
                    </form>
                @endcan

                <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                    @foreach ($project->members as $member)
                        <li wire:key="project-member-{{ $member->id }}" class="flex items-center gap-3 py-3">
                            <flux:avatar :initials="$member->initials()" size="sm" />

                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-semibold text-zinc-900 dark:text-white">{{ $member->name }}</p>
                                <p class="truncate text-xs text-zinc-400 dark:text-zinc-500">{{ $member->email }}</p>
                            </div>

                            @if ($member->id === $project->owner_id)
                                <flux:badge color="brand" size="sm">{{ __('Owner') }}</flux:badge>
                            @elseif (auth()->user()->can('manageMembers', $project))
                                <flux:select
                                    :value="$member->pivot->role"
                                    wire:change="updateMemberRole({{ $member->id }}, $event.target.value)"
                                    class="max-w-32"
                                >
                                    @foreach (MemberRole::cases() as $role)
                                        <flux:select.option :value="$role->value">{{ $role->label() }}</flux:select.option>
                                    @endforeach
                                </flux:select>

                                <flux:button
                                    variant="ghost"
                                    size="xs"
                                    icon="trash"
                                    class="text-red-600! dark:text-red-400!"
                                    wire:click="removeMember({{ $member->id }})"
                                    wire:confirm="{{ __('Remove :name from this project?', ['name' => $member->name]) }}"
                                />
                            @else
                                <flux:badge color="zinc" size="sm">{{ MemberRole::tryFrom($member->pivot->role)?->label() }}</flux:badge>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>

        <section class="tf-panel">
            <div class="tf-panel-header">
                <div class="flex items-center gap-3">
                    <span class="tf-icon-tile-mint size-9">
                        <flux:icon name="clipboard-document-list" variant="micro" class="size-4.5" />
                    </span>
                    <div>
                        <flux:heading size="sm" level="2">{{ __('Recent Tasks') }}</flux:heading>
                        <flux:text class="text-sm">{{ __('The newest work in this project.') }}</flux:text>
                    </div>
                </div>

                <flux:button :href="route('tasks.index')" variant="ghost" size="sm" icon-trailing="arrow-right" wire:navigate>
                    {{ __('View all') }}
                </flux:button>
            </div>

            @if ($this->recentTasks->isEmpty())
                <div class="p-5">
                    <x-empty-state
                        icon="clipboard-document-list"
                        :heading="__('No tasks yet')"
                        :description="__('Tasks created for this project will appear here.')"
                    />
                </div>
            @else
                <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                    @foreach ($this->recentTasks as $task)
                        <li wire:key="project-task-{{ $task->id }}" class="flex items-center gap-3 px-5 py-3.5">
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('tasks.show', $task) }}" wire:navigate class="block truncate text-sm font-semibold text-zinc-900 hover:text-brand-600 dark:text-white dark:hover:text-brand-300">
                                    {{ $task->title }}
                                </a>
                                <p class="mt-1 text-xs text-zinc-400 dark:text-zinc-500">
                                    {{ $task->board?->name ?? __('No board') }}
                                    @if ($task->due_date)
                                        &middot; {{ $task->due_date->format('M j, Y') }}
                                    @endif
                                </p>
                            </div>

                            <x-priority-badge :priority="$task->priority" :show-label="false" />
                            <x-status-badge :status="$task->status" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    @can('update', $project)
        <section class="tf-panel">
            <div class="tf-panel-header">
                <div class="flex items-center gap-3">
                    <span class="tf-icon-tile size-9">
                        <flux:icon name="adjustments-horizontal" variant="micro" class="size-4.5" />
                    </span>
                    <div>
                        <flux:heading size="sm" level="2">{{ __('Project Actions') }}</flux:heading>
                        <flux:text class="text-sm">{{ __('Close out or archive this project when the work is done.') }}</flux:text>
                    </div>
                </div>
            </div>

            <div class="tf-panel-body flex flex-wrap items-center gap-2">
                @if ($project->status === ProjectStatus::Completed)
                    <flux:button variant="ghost" icon="arrow-uturn-left" wire:click="reopenProject">{{ __('Reopen Project') }}</flux:button>
                @else
                    <flux:button variant="primary" icon="check-circle" wire:click="completeProject">{{ __('Mark Completed') }}</flux:button>
                @endif

                @if ($project->isArchived())
                    <flux:button variant="ghost" icon="arrow-uturn-left" wire:click="restoreProject">{{ __('Restore Project') }}</flux:button>
                @else
                    <flux:button variant="ghost" icon="archive-box" wire:click="archiveProject">{{ __('Archive Project') }}</flux:button>
                @endif
            </div>
        </section>
    @endcan
</div>
