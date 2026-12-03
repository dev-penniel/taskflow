<?php

use App\Enums\BoardStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\Task;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\NotificationDispatcher;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Board')] class extends Component
{
    public Board $board;

    public ?int $createColumnId = null;

    public string $newTitle = '';

    public string $newDescription = '';

    public string $newPriority = 'medium';

    public string $newDueDate = '';

    /** @var array<int, int|string> */
    public array $newAssigneeIds = [];

    public function mount(Board $board): void
    {
        Gate::authorize('view', $board);

        $this->board = $board->load(['business', 'project', 'members']);
        $this->newDueDate = now()->addWeek()->toDateString();
    }

    /**
     * Get the workflow columns with their tasks.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, BoardColumn>
     */
    #[Computed]
    public function columns()
    {
        $columns = $this->board->columns()
            ->with(['tasks' => fn ($query) => $query
                ->with('assignees')
                ->withCount(['comments', 'attachments'])
                ->orderByRaw('due_date IS NULL')
                ->orderBy('due_date')
                ->orderBy('title')])
            ->get();

        $unassigned = $this->board->tasks()
            ->whereNull('board_column_id')
            ->with('assignees')
            ->withCount(['comments', 'attachments'])
            ->orderByRaw('due_date IS NULL')
            ->orderBy('due_date')
            ->get();

        foreach ($unassigned as $task) {
            $column = $columns->firstWhere('maps_to', $task->status) ?? $columns->first();

            $column?->tasks->push($task);
        }

        return $columns;
    }

    /**
     * Get the users who can be assigned work on this board.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function assignableUsers()
    {
        $businessUsers = $this->board->business->members()
            ->where('users.is_active', true)
            ->where('business_user.is_active', true)
            ->get();

        $projectUsers = $this->board->project->members()->where('users.is_active', true)->get();

        return $businessUsers
            ->merge($projectUsers)
            ->merge($this->board->members()->where('users.is_active', true)->get())
            ->unique('id')
            ->sortBy('name')
            ->values();
    }

    /**
     * Get the board's task statistics.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        $tasks = $this->board->tasks();

        return [
            'total' => (clone $tasks)->count(),
            'completed' => (clone $tasks)->where('status', TaskStatus::Completed)->count(),
            'overdue' => (clone $tasks)->overdue()->count(),
        ];
    }

    /**
     * Open the create-task modal for a column.
     */
    public function openTaskModal(int $columnId): void
    {
        abort_unless($this->board->canContribute(auth()->user()), 403);

        $this->createColumnId = $columnId;
        $this->resetValidation();

        Flux::modal('board-task-create')->show();
    }

    /**
     * Create a task directly on the board.
     */
    public function createTask(): void
    {
        abort_unless($this->board->canContribute(auth()->user()), 403);

        Gate::authorize('create', Task::class);

        $validated = $this->validate([
            'createColumnId' => [
                'required',
                'integer',
                Rule::exists('board_columns', 'id')->where('board_id', $this->board->id),
            ],
            'newTitle' => ['required', 'string', 'max:255'],
            'newDescription' => ['nullable', 'string', 'max:5000'],
            'newPriority' => ['required', Rule::enum(TaskPriority::class)],
            'newDueDate' => ['nullable', 'date'],
            'newAssigneeIds' => ['array'],
            'newAssigneeIds.*' => ['integer', Rule::in($this->assignableUsers->pluck('id')->all())],
        ]);

        $column = $this->board->columns()->findOrFail($validated['createColumnId']);
        $status = $column->maps_to;

        $task = DB::transaction(function () use ($validated, $column, $status): Task {
            $task = Task::create([
                'business_id' => $this->board->business_id,
                'project_id' => $this->board->project_id,
                'board_id' => $this->board->id,
                'board_column_id' => $column->id,
                'title' => $validated['newTitle'],
                'description' => $validated['newDescription'] ?? null,
                'priority' => $validated['newPriority'],
                'due_date' => $validated['newDueDate'] ?? null,
                'status' => $status,
                'completed_at' => $status->isCompleted() ? now() : null,
            ]);

            $assignees = array_map('intval', $validated['newAssigneeIds'] ?? []);
            $task->syncAssignees($assignees);

            return $task;
        });

        app(ActivityLogger::class)->log(
            $task,
            auth()->user(),
            'created',
            __(':name created this task.', ['name' => auth()->user()->name]),
        );

        app(ActivityLogger::class)->log(
            $this->board,
            auth()->user(),
            'created',
            __(':name added :task to :column.', [
                'name' => auth()->user()->name,
                'task' => $task->title,
                'column' => $column->name,
            ]),
        );

        if ($task->assignees->isNotEmpty()) {
            app(NotificationDispatcher::class)->taskAssigned($task, auth()->user(), $task->assignees);
        }

        $this->reset('createColumnId', 'newTitle', 'newDescription', 'newPriority', 'newDueDate', 'newAssigneeIds');
        $this->newPriority = TaskPriority::Medium->value;
        $this->newDueDate = now()->addWeek()->toDateString();

        unset($this->columns, $this->stats);

        Flux::modal('board-task-create')->close();
        Flux::toast(variant: 'success', text: __('Task created.'));
    }

    /**
     * Move a task to another workflow column.
     */
    public function moveTask(int $taskId, int $columnId): void
    {
        $task = $this->board->tasks()->findOrFail($taskId);

        Gate::authorize('updateStatus', $task);

        $column = $this->board->columns()->findOrFail($columnId);

        $oldStatus = $task->status;
        $newStatus = $column->maps_to;

        $task->update([
            'board_column_id' => $column->id,
            'status' => $newStatus,
            'completed_at' => $newStatus->isCompleted() ? ($task->completed_at ?? now()) : null,
        ]);

        if ($oldStatus !== $newStatus) {
            app(ActivityLogger::class)->log(
                $task,
                auth()->user(),
                $newStatus->isCompleted() ? 'completed' : 'status_changed',
                __(':name moved this task from :from to :to.', [
                    'name' => auth()->user()->name,
                    'from' => $oldStatus->label(),
                    'to' => $newStatus->label(),
                ]),
                ['from' => $oldStatus->value, 'to' => $newStatus->value],
            );

            app(NotificationDispatcher::class)->statusChanged(
                $task,
                auth()->user(),
                $oldStatus->label(),
                $newStatus->label(),
            );
        }

        unset($this->columns, $this->stats);

        Flux::toast(variant: 'success', text: __('Task moved to :column.', ['column' => $column->name]));
    }

    /**
     * Open a task from the board.
     */
    public function openTask(int $taskId): void
    {
        $this->redirectRoute('tasks.show', $taskId, navigate: true);
    }

    public function completeBoard(): void
    {
        Gate::authorize('complete', $this->board);

        $this->board->update([
            'status' => BoardStatus::Completed,
            'completed_at' => now(),
        ]);

        Flux::toast(variant: 'success', text: __('Board completed.'));
    }

    public function archiveBoard(): void
    {
        Gate::authorize('archive', $this->board);

        $this->board->update(['status' => BoardStatus::Archived]);

        Flux::toast(variant: 'success', text: __('Board archived.'));
    }

    public function restoreBoard(): void
    {
        Gate::authorize('archive', $this->board);

        $this->board->update([
            'status' => BoardStatus::Active,
            'completed_at' => null,
        ]);

        Flux::toast(variant: 'success', text: __('Board restored.'));
    }
}; ?>

@php($progress = $this->stats['total'] > 0 ? (int) round(($this->stats['completed'] / $this->stats['total']) * 100) : 0)

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <flux:badge :color="$board->status->color()" size="sm">{{ $board->status->label() }}</flux:badge>

                @if ($board->isOverdue())
                    <flux:badge color="red" size="sm">{{ __('Overdue') }}</flux:badge>
                @endif

                @if ($board->isDueSoon())
                    <flux:badge color="amber" size="sm">{{ __('Due soon') }}</flux:badge>
                @endif
            </div>

            <h1 class="mt-3 text-2xl font-semibold tracking-tight text-zinc-900 dark:text-white">{{ $board->name }}</h1>

            <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                <span>{{ $board->business->name }}</span>
                <span class="text-zinc-300 dark:text-zinc-600">/</span>
                <a href="{{ route('projects.show', $board->project) }}" wire:navigate class="hover:text-brand-600 dark:hover:text-brand-300">{{ $board->project->name }}</a>

                @if ($board->due_date)
                    <span class="text-zinc-300 dark:text-zinc-600">/</span>
                    <span @class([
                        'inline-flex items-center gap-1.5',
                        'font-semibold text-red-600 dark:text-red-400' => $board->isOverdue(),
                    ])>
                        <flux:icon name="calendar-days" variant="micro" class="size-3.5" />
                        {{ $board->due_date->format('M j, Y') }}
                    </span>
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @can('update', $board)
                <flux:button :href="route('boards.edit', $board)" variant="primary" size="sm" icon="pencil" wire:navigate>
                    {{ __('Edit Board') }}
                </flux:button>
            @endcan

            @if ($board->status === BoardStatus::Active)
                @can('complete', $board)
                    <flux:button variant="ghost" size="sm" icon="check-circle" wire:click="completeBoard">
                        {{ __('Complete') }}
                    </flux:button>
                @endcan
            @else
                @can('archive', $board)
                    <flux:button variant="ghost" size="sm" icon="arrow-uturn-left" wire:click="restoreBoard">
                        {{ __('Restore') }}
                    </flux:button>
                @endcan
            @endif
        </div>
    </div>

    @if ($board->description)
        <p class="max-w-3xl text-sm leading-6 text-zinc-600 dark:text-zinc-300">{{ $board->description }}</p>
    @endif

    <div class="grid gap-4 lg:grid-cols-[1fr_auto]">
        <div class="rounded-2xl border border-zinc-200/80 bg-white p-4 dark:border-white/10 dark:bg-zinc-900">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="tf-label">{{ __('Board progress') }}</p>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                        {{ __(':completed of :total tasks completed', ['completed' => $this->stats['completed'], 'total' => $this->stats['total']]) }}
                    </p>
                </div>
                <span class="text-2xl font-semibold text-zinc-900 dark:text-white">{{ $progress }}%</span>
            </div>

            <div class="tf-progress mt-3">
                <div style="width: {{ $progress }}%"></div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-4 rounded-2xl border border-zinc-200/80 bg-white p-4 dark:border-white/10 dark:bg-zinc-900">
            <div>
                <p class="tf-label">{{ __('Members') }}</p>
                <div class="mt-2">
                    <x-assignee-stack :users="$board->members" :max="4" />
                </div>
            </div>

            <div class="border-s border-zinc-100 ps-4 dark:border-white/10">
                <p class="tf-label">{{ __('Overdue') }}</p>
                <p @class([
                    'mt-1 text-xl font-semibold',
                    'text-red-600 dark:text-red-400' => $this->stats['overdue'] > 0,
                    'text-zinc-900 dark:text-white' => $this->stats['overdue'] === 0,
                ])>{{ $this->stats['overdue'] }}</p>
            </div>
        </div>
    </div>

    @php($canCreateTasks = $board->canContribute(auth()->user()) && auth()->user()->can('create', Task::class))

    <x-board-kanban :columns="$this->columns" :board="$board" :can-contribute="$board->canContribute(auth()->user())" :can-create-tasks="$canCreateTasks" />

    <livewire:pages::collaboration.feed
        subject-type="board"
        :subject-id="$board->id"
        :key="'board-feed-'.$board->id"
    />

    @if ($canCreateTasks)
        <flux:modal name="board-task-create" class="max-w-xl">
        <form wire:submit="createTask" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('New task') }}</flux:heading>
                <flux:subheading>{{ __('Add a card to this board and assign the people responsible.') }}</flux:subheading>
            </div>

            <flux:input wire:model="newTitle" :label="__('Title')" required autofocus />

            <flux:textarea wire:model="newDescription" :label="__('Description')" rows="3" />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="newPriority" :label="__('Priority')" required>
                    @foreach (TaskPriority::cases() as $priority)
                        <flux:select.option :value="$priority->value">{{ $priority->label() }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:input wire:model="newDueDate" :label="__('Due Date')" type="date" />
            </div>

            <div>
                <p class="tf-label mb-2">{{ __('Assignees') }}</p>
                <div class="grid max-h-48 gap-2 overflow-y-auto rounded-xl border border-zinc-200 p-3 sm:grid-cols-2 dark:border-white/10">
                    @forelse ($this->assignableUsers as $user)
                        <label wire:key="board-assignee-{{ $user->id }}" class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-zinc-50 dark:hover:bg-white/5">
                            <flux:checkbox wire:model="newAssigneeIds" :value="$user->id" />
                            <flux:avatar :initials="$user->initials()" size="xs" />
                            <span class="truncate text-zinc-700 dark:text-zinc-200">{{ $user->name }}</span>
                        </label>
                    @empty
                        <p class="text-sm text-zinc-400 dark:text-zinc-500">{{ __('No eligible assignees.') }}</p>
                    @endforelse
                </div>

                @error('newAssigneeIds.*')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="primary">{{ __('Create Task') }}</flux:button>
            </div>
        </form>
        </flux:modal>
    @endif
</div>
