<?php

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Support\BusinessContext;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('My Tasks')] class extends Component
{
    #[Url(history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $project = '';

    #[Url(history: true)]
    public bool $overdue = false;

    /**
     * Get the authenticated user's filtered tasks grouped into kanban columns.
     *
     * @return array<string, \Illuminate\Support\Collection<int, Task>>
     */
    #[Computed]
    public function tasksByStatus(): array
    {
        $tasks = Task::query()
            ->assignedTo(Auth::user())
            ->with('project')
            ->when(app(BusinessContext::class)->id(), fn ($query, $businessId) => $query->where('business_id', $businessId))
            ->when($this->search !== '', fn ($query) => $query->where('title', 'like', '%'.$this->search.'%'))
            ->when($this->project !== '', fn ($query) => $query->where('project_id', $this->project))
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
     * Get the projects that have tasks assigned to the authenticated user.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Project>
     */
    #[Computed]
    public function projects()
    {
        return Project::query()
            ->whereHas('tasks', fn ($query) => $query->assignedTo(Auth::user()))
            ->when(app(BusinessContext::class)->id(), fn ($query, $businessId) => $query->where('business_id', $businessId))
            ->orderBy('name')
            ->get();
    }

    /**
     * Get summary counts for the authenticated user's tasks.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        $tasks = Task::query()
            ->assignedTo(Auth::user())
            ->when(app(BusinessContext::class)->id(), fn ($query, $businessId) => $query->where('business_id', $businessId));

        return [
            'pending' => (clone $tasks)->where('status', TaskStatus::Pending)->count(),
            'in_progress' => (clone $tasks)->where('status', TaskStatus::InProgress)->count(),
            'completed' => (clone $tasks)->where('status', TaskStatus::Completed)->count(),
            'overdue' => (clone $tasks)->overdue()->count(),
        ];
    }

    /**
     * Move one of the authenticated user's tasks to a different kanban column.
     */
    public function moveTask(int $taskId, string $status): void
    {
        $task = Task::query()
            ->assignedTo(Auth::user())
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
        $this->reset('search', 'project', 'overdue');
    }
}; ?>

<div class="space-y-6">
    <x-page-header :title="__('My Tasks')" :description="__('Everything assigned to you. Drag cards between columns to keep your status up to date.')" />

    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-stat-card :label="__('Pending')" :value="$this->stats['pending']" icon="clock" />
        <x-stat-card :label="__('In Progress')" :value="$this->stats['in_progress']" icon="arrow-path" tone="blue" />
        <x-stat-card :label="__('Completed')" :value="$this->stats['completed']" icon="check-circle" tone="mint" />
        <x-stat-card :label="__('Overdue')" :value="$this->stats['overdue']" icon="exclamation-triangle" tone="red" />
    </div>

    <div class="tf-filter-bar">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            :placeholder="__('Search my tasks...')"
            class="lg:max-w-xs"
            clearable
        />

        <flux:select wire:model.live="project" class="lg:w-52">
            <flux:select.option value="">{{ __('All projects') }}</flux:select.option>
            @foreach ($this->projects as $projectOption)
                <flux:select.option :value="$projectOption->id">{{ $projectOption->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:checkbox wire:model.live="overdue" :label="__('Overdue only')" />

        @if ($search !== '' || $project !== '' || $overdue)
            <flux:button wire:click="clearFilters" variant="ghost" size="sm" icon="x-mark">
                {{ __('Clear filters') }}
            </flux:button>
        @endif

        <span class="text-xs font-medium text-zinc-400 lg:ms-auto dark:text-zinc-500">
            {{ trans_choice(':count task|:count tasks', collect($this->tasksByStatus)->flatten()->count()) }}
        </span>
    </div>

    <x-task-board :tasks-by-status="$this->tasksByStatus" :show-assignee="false" />
</div>
