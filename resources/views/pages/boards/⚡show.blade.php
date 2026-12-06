<?php

use App\Enums\BoardStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\BoardNote;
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

    public string $tab = 'board';

    public ?int $createColumnId = null;

    public string $newTitle = '';

    public string $newDescription = '';

    public string $newPriority = 'medium';

    public string $newDueDate = '';

    /** @var array<int, int|string> */
    public array $newAssigneeIds = [];

    public string $noteTitle = '';

    public string $noteBody = '';

    public string $noteColor = 'amber';

    public ?int $editingNoteId = null;

    public string $editingNoteTitle = '';

    public string $editingNoteBody = '';

    public string $editingNoteColor = 'amber';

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
     * @return \Illuminate\Database\Eloquent\Collection<int, BoardNote>
     */
    #[Computed]
    public function notes()
    {
        return $this->board->notes()->with('user')->get();
    }

    #[Computed]
    public function canCreateNotes(): bool
    {
        return Gate::allows('comment', $this->board);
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

    public function addNote(): void
    {
        Gate::authorize('comment', $this->board);

        $validated = $this->validate([
            'noteTitle' => ['nullable', 'string', 'max:120'],
            'noteBody' => ['required', 'string', 'max:5000'],
            'noteColor' => ['required', 'string', Rule::in(BoardNote::availableColors())],
        ]);

        $this->board->notes()->create([
            'user_id' => auth()->id(),
            'title' => $validated['noteTitle'] ?: null,
            'body' => $validated['noteBody'],
            'color' => $validated['noteColor'],
        ]);

        $this->reset('noteTitle', 'noteBody');
        $this->noteColor = 'amber';
        $this->tab = 'notes';
        unset($this->notes);

        Flux::toast(variant: 'success', text: __('Note added.'));
    }

    public function startEditingNote(int $noteId): void
    {
        $note = $this->board->notes()->findOrFail($noteId);

        Gate::authorize('update', $note);

        $this->editingNoteId = $note->id;
        $this->editingNoteTitle = (string) $note->title;
        $this->editingNoteBody = $note->body;
        $this->editingNoteColor = $note->color;
        $this->tab = 'notes';
    }

    public function updateNote(): void
    {
        if ($this->editingNoteId === null) {
            return;
        }

        $note = $this->board->notes()->findOrFail($this->editingNoteId);

        Gate::authorize('update', $note);

        $validated = $this->validate([
            'editingNoteTitle' => ['nullable', 'string', 'max:120'],
            'editingNoteBody' => ['required', 'string', 'max:5000'],
            'editingNoteColor' => ['required', 'string', Rule::in(BoardNote::availableColors())],
        ]);

        $note->update([
            'title' => $validated['editingNoteTitle'] ?: null,
            'body' => $validated['editingNoteBody'],
            'color' => $validated['editingNoteColor'],
        ]);

        $this->reset('editingNoteId', 'editingNoteTitle', 'editingNoteBody');
        $this->editingNoteColor = 'amber';
        $this->tab = 'notes';
        unset($this->notes);

        Flux::toast(variant: 'success', text: __('Note updated.'));
    }

    public function cancelEditingNote(): void
    {
        $this->reset('editingNoteId', 'editingNoteTitle', 'editingNoteBody');
        $this->editingNoteColor = 'amber';
    }

    public function deleteNote(int $noteId): void
    {
        $note = $this->board->notes()->findOrFail($noteId);

        Gate::authorize('delete', $note);

        $note->delete();
        $this->tab = 'notes';
        unset($this->notes);

        Flux::toast(variant: 'success', text: __('Note deleted.'));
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

    <div class="flex flex-wrap gap-2">
        <button
            type="button"
            wire:click="$set('tab', 'board')"
            @class([
                'inline-flex items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold transition',
                'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' => $tab === 'board',
                'bg-white text-zinc-600 ring-1 ring-zinc-200 hover:text-zinc-900 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-white/10 dark:hover:text-white' => $tab !== 'board',
            ])
        >
            <flux:icon name="view-columns" variant="micro" class="size-4" />
            {{ __('Board') }}
        </button>

        <button
            type="button"
            wire:click="$set('tab', 'notes')"
            @class([
                'inline-flex items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold transition',
                'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' => $tab === 'notes',
                'bg-white text-zinc-600 ring-1 ring-zinc-200 hover:text-zinc-900 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-white/10 dark:hover:text-white' => $tab !== 'notes',
            ])
        >
            <flux:icon name="document-text" variant="micro" class="size-4" />
            {{ __('Notes') }}
            <span class="rounded-full bg-black/10 px-1.5 py-0.5 text-[10px] leading-none dark:bg-white/10">{{ $this->notes->count() }}</span>
        </button>
    </div>

    @if ($tab === 'board')
        <x-board-kanban :columns="$this->columns" :board="$board" :can-contribute="$board->canContribute(auth()->user())" :can-create-tasks="$canCreateTasks" />

        <livewire:pages::collaboration.feed
            subject-type="board"
            :subject-id="$board->id"
            :key="'board-feed-'.$board->id"
        />
    @else
        <div class="grid gap-6 xl:grid-cols-[minmax(0,24rem)_1fr]">
            <section class="tf-panel self-start">
                <div class="tf-panel-header">
                    <div>
                        <flux:heading size="sm" level="2">{{ __('Add a sticky note') }}</flux:heading>
                        <flux:text class="text-sm">{{ __('Keep ideas and reminders here. Notes are not tied to dates.') }}</flux:text>
                    </div>
                </div>

                <div class="tf-panel-body">
                    @if ($this->canCreateNotes)
                        <form wire:submit="addNote" class="space-y-4">
                            <flux:input wire:model="noteTitle" :label="__('Title (optional)')" :placeholder="__('Quick idea')" />

                            <flux:textarea wire:model="noteBody" :label="__('Note')" rows="5" required :placeholder="__('Write a note for this board...')" />

                            <div>
                                <p class="tf-label mb-2">{{ __('Color') }}</p>
                                <div class="flex flex-wrap gap-2">
                                    @foreach (\App\Models\BoardNote::availableColors() as $color)
                                        <label wire:key="note-color-{{ $color }}" class="cursor-pointer">
                                            <input type="radio" wire:model="noteColor" value="{{ $color }}" class="peer sr-only">
                                            <span @class([
                                                'block size-7 rounded-full ring-2 ring-offset-2 ring-offset-white transition peer-checked:ring-zinc-900 dark:ring-offset-zinc-900 dark:peer-checked:ring-white',
                                                'bg-amber-300' => $color === 'amber',
                                                'bg-emerald-300' => $color === 'mint',
                                                'bg-sky-300' => $color === 'sky',
                                                'bg-rose-300' => $color === 'rose',
                                                'bg-violet-300' => $color === 'violet',
                                                'bg-zinc-300' => $color === 'zinc',
                                                'ring-transparent' => $noteColor !== $color,
                                            ])></span>
                                            <span class="sr-only">{{ $color }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('noteColor') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                            </div>

                            <div class="flex justify-end">
                                <flux:button type="submit" variant="primary" size="sm" icon="plus">{{ __('Add note') }}</flux:button>
                            </div>
                        </form>
                    @else
                        <flux:text>{{ __('You have read-only access to notes on this board.') }}</flux:text>
                    @endif
                </div>
            </section>

            <section class="space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <flux:heading size="sm" level="2">{{ __('Sticky notes') }}</flux:heading>
                        <flux:text class="text-sm">{{ trans_choice(':count note|:count notes', $this->notes->count()) }}</flux:text>
                    </div>
                </div>

                @if ($this->notes->isEmpty())
                    <x-empty-state
                        icon="document-text"
                        :heading="__('No notes yet')"
                        :description="__('Add a sticky note to capture ideas, reminders, or context for this board.')"
                    />
                @else
                    <div class="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3">
                        @foreach ($this->notes as $note)
                            @php($noteColor = $note->color)
                            <article wire:key="board-note-{{ $note->id }}" @class([
                                'rounded-2xl border p-4 shadow-sm',
                                'border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-50' => $noteColor === 'amber',
                                'border-emerald-200 bg-emerald-50 text-emerald-950 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-50' => $noteColor === 'mint',
                                'border-sky-200 bg-sky-50 text-sky-950 dark:border-sky-500/20 dark:bg-sky-500/10 dark:text-sky-50' => $noteColor === 'sky',
                                'border-rose-200 bg-rose-50 text-rose-950 dark:border-rose-500/20 dark:bg-rose-500/10 dark:text-rose-50' => $noteColor === 'rose',
                                'border-violet-200 bg-violet-50 text-violet-950 dark:border-violet-500/20 dark:bg-violet-500/10 dark:text-violet-50' => $noteColor === 'violet',
                                'border-zinc-200 bg-zinc-50 text-zinc-950 dark:border-white/10 dark:bg-white/5 dark:text-zinc-50' => $noteColor === 'zinc',
                            ])>
                                @if ($editingNoteId === $note->id)
                                    <form wire:submit="updateNote" class="space-y-3">
                                        <flux:input wire:model="editingNoteTitle" :label="__('Title (optional)')" size="sm" />
                                        <flux:textarea wire:model="editingNoteBody" :label="__('Note')" rows="4" />
                                        <div class="flex flex-wrap gap-2">
                                            @foreach (\App\Models\BoardNote::availableColors() as $color)
                                                <label wire:key="edit-note-color-{{ $note->id }}-{{ $color }}" class="cursor-pointer">
                                                    <input type="radio" wire:model="editingNoteColor" value="{{ $color }}" class="peer sr-only">
                                                    <span @class([
                                                        'block size-6 rounded-full ring-2 ring-offset-2 ring-offset-white transition peer-checked:ring-zinc-900 dark:ring-offset-zinc-900 dark:peer-checked:ring-white',
                                                        'bg-amber-300' => $color === 'amber',
                                                        'bg-emerald-300' => $color === 'mint',
                                                        'bg-sky-300' => $color === 'sky',
                                                        'bg-rose-300' => $color === 'rose',
                                                        'bg-violet-300' => $color === 'violet',
                                                        'bg-zinc-300' => $color === 'zinc',
                                                        'ring-transparent' => $editingNoteColor !== $color,
                                                    ])></span>
                                                </label>
                                            @endforeach
                                        </div>
                                        <div class="flex justify-end gap-2">
                                            <flux:button type="button" variant="ghost" size="sm" wire:click="cancelEditingNote">{{ __('Cancel') }}</flux:button>
                                            <flux:button type="submit" variant="primary" size="sm">{{ __('Save') }}</flux:button>
                                        </div>
                                    </form>
                                @else
                                    @if ($note->title)
                                        <h3 class="text-sm font-semibold">{{ $note->title }}</h3>
                                    @endif

                                    <p @class(['whitespace-pre-line text-sm leading-6', 'mt-2' => (bool) $note->title])>{{ $note->body }}</p>

                                    <div class="mt-4 flex items-center justify-between gap-3 text-xs opacity-75">
                                        <span>{{ $note->user->name }}</span>
                                        <span>{{ $note->created_at->diffForHumans() }}</span>
                                    </div>

                                    @canany(['update', 'delete'], $note)
                                        <div class="mt-3 flex items-center gap-1">
                                            @can('update', $note)
                                                <flux:button variant="ghost" size="xs" icon="pencil" wire:click="startEditingNote({{ $note->id }})">{{ __('Edit') }}</flux:button>
                                            @endcan
                                            @can('delete', $note)
                                                <flux:button variant="ghost" size="xs" icon="trash" class="text-red-600! dark:text-red-400!" wire:click="deleteNote({{ $note->id }})" wire:confirm="{{ __('Delete this note?') }}">{{ __('Delete') }}</flux:button>
                                            @endcan
                                        </div>
                                    @endcanany
                                @endif
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>
    @endif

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
