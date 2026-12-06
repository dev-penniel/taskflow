<?php

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\BusinessContext;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Tasks')] class extends Component
{
    #[Url(history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $project = '';

    #[Url(history: true)]
    public string $assignee = '';

    #[Url(history: true)]
    public bool $overdue = false;

    public function mount(): void
    {
        Gate::authorize('viewAny', Task::class);
    }

    /**
     * Get the filtered tasks grouped into kanban columns.
     *
     * @return array<string, \Illuminate\Support\Collection<int, Task>>
     */
    #[Computed]
    public function tasksByStatus(): array
    {
        $tasks = Task::query()
            ->visibleTo(auth()->user())
            ->with(['project', 'assignedUser'])
            ->when(app(BusinessContext::class)->id(), fn ($query, $businessId) => $query->where('business_id', $businessId))
            ->when($this->search !== '', fn ($query) => $query->where('title', 'like', '%'.$this->search.'%'))
            ->when($this->project !== '', fn ($query) => $query->where('project_id', $this->project))
            ->when($this->assignee !== '', fn ($query) => $query->where('assigned_user_id', $this->assignee))
            ->when($this->overdue, fn ($query) => $query->overdue())
            ->orderByRaw('due_date IS NULL')
            ->orderBy('due_date')
            ->orderBy('title')
            ->get();

        $grouped = $tasks->groupBy(fn (Task $task) => $task->status->value);

        return collect(TaskStatus::cases())
            ->mapWithKeys(fn (TaskStatus $status) => [$status->value => $grouped->get($status->value, collect())])
            ->all();
    }

    /**
     * Get the projects available for filtering.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Project>
     */
    #[Computed]
    public function projects()
    {
        return Project::query()
            ->visibleTo(auth()->user())
            ->when(app(BusinessContext::class)->id(), fn ($query, $businessId) => $query->where('business_id', $businessId))
            ->orderBy('name')
            ->get();
    }

    /**
     * Get the users available for filtering.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function users()
    {
        $businessId = app(BusinessContext::class)->id();

        return User::query()
            ->when($businessId, fn ($query) => $query->whereHas('businesses', fn ($members) => $members
                ->where('businesses.id', $businessId)
                ->where('business_user.is_active', true)))
            ->orderBy('name')
            ->get();
    }

    /**
     * Move a task to a different kanban column.
     */
    public function moveTask(int $taskId, string $status): void
    {
        Gate::authorize('viewAny', Task::class);

        $task = Task::query()
            ->visibleTo(auth()->user())
            ->with(['board.columns', 'project'])
            ->findOrFail($taskId);

        Gate::authorize('updateStatus', $task);

        $validated = validator(
            ['status' => $status],
            ['status' => ['required', Rule::enum(TaskStatus::class)]],
        )->validate();

        $newStatus = TaskStatus::from($validated['status']);
        $oldStatus = $task->status;

        if ($oldStatus === $newStatus) {
            return;
        }

        $column = $task->board?->columns()
            ->where('maps_to', $newStatus->value)
            ->orderBy('position')
            ->first();

        $task->update([
            'status' => $newStatus,
            'board_column_id' => $column?->id ?? $task->board_column_id,
            'completed_at' => $newStatus->isCompleted() ? ($task->completed_at ?? now()) : null,
        ]);

        app(\App\Services\ActivityLogger::class)->log(
            $task,
            auth()->user(),
            $newStatus->isCompleted() ? 'completed' : 'status_changed',
            __(':name moved the task from :from to :to.', [
                'name' => auth()->user()->name,
                'from' => $oldStatus->label(),
                'to' => $newStatus->label(),
            ]),
            ['from' => $oldStatus->value, 'to' => $newStatus->value],
        );

        app(\App\Services\NotificationDispatcher::class)->statusChanged(
            $task,
            auth()->user(),
            $oldStatus->label(),
            $newStatus->label(),
        );

        Flux::toast(
            variant: 'success',
            text: __('Task moved to :status.', ['status' => $newStatus->label()]),
        );
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'project', 'assignee', 'overdue');
    }
}; ?>

<div class="space-y-6">
    <x-page-header
        :title="__('Tasks')"
        :description="auth()->user()->can('create', Task::class)
            ? __('Drag cards between columns to update their status, or use the card menu.')
            : __('Review every task you have access to across your projects and boards.')"
    >
        <x-slot:actions>
            @can('create', Task::class)
                <flux:button :href="route('tasks.create')" variant="primary" icon="plus" wire:navigate>
                    {{ __('New Task') }}
                </flux:button>
            @endcan
            <x-help-link help-key="tasks" />
        </x-slot:actions>
    </x-page-header>

    <div class="tf-filter-bar" data-tutorial="tasks-filters">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            :placeholder="__('Search task titles...')"
            class="lg:max-w-xs"
            clearable
        />

        <flux:select wire:model.live="project" class="lg:w-52">
            <flux:select.option value="">{{ __('All projects') }}</flux:select.option>
            @foreach ($this->projects as $projectOption)
                <flux:select.option :value="$projectOption->id">{{ $projectOption->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="assignee" class="lg:w-52">
            <flux:select.option value="">{{ __('All assignees') }}</flux:select.option>
            @foreach ($this->users as $user)
                <flux:select.option :value="$user->id">{{ $user->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:checkbox wire:model.live="overdue" :label="__('Overdue only')" />

        @if ($search !== '' || $project !== '' || $assignee !== '' || $overdue)
            <flux:button wire:click="clearFilters" variant="ghost" size="sm" icon="x-mark">
                {{ __('Clear filters') }}
            </flux:button>
        @endif

        <span class="text-xs font-medium text-zinc-400 lg:ms-auto dark:text-zinc-500">
            {{ trans_choice(':count task|:count tasks', collect($this->tasksByStatus)->flatten()->count()) }}
        </span>
    </div>

    <div data-tutorial="task-board">
        <x-task-board :tasks-by-status="$this->tasksByStatus" />
    </div>
</div>
