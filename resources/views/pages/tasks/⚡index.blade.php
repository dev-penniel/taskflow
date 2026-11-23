<?php

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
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
            ->with(['project', 'assignedUser'])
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
        return Project::query()->orderBy('name')->get();
    }

    /**
     * Get the users available for filtering.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function users()
    {
        return User::query()->orderBy('name')->get();
    }

    /**
     * Move a task to a different kanban column.
     */
    public function moveTask(int $taskId, string $status): void
    {
        Gate::authorize('viewAny', Task::class);

        $task = Task::query()->findOrFail($taskId);

        Gate::authorize('updateStatus', $task);

        $validated = validator(
            ['status' => $status],
            ['status' => ['required', Rule::enum(TaskStatus::class)]],
        )->validate();

        $newStatus = TaskStatus::from($validated['status']);

        if ($task->status === $newStatus) {
            return;
        }

        $task->update([
            'status' => $newStatus,
            'completed_at' => $newStatus->isCompleted() ? ($task->completed_at ?? now()) : null,
        ]);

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
    <x-page-header :title="__('Tasks')" :description="__('Drag cards between columns to update their status, or use the card menu.')">
        <x-slot:actions>
            <flux:button :href="route('tasks.create')" variant="primary" icon="plus" wire:navigate>
                {{ __('New Task') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="tf-filter-bar">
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

    <x-task-board :tasks-by-status="$this->tasksByStatus" />
</div>
