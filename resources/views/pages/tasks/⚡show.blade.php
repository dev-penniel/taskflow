<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Services\ActivityLogger;
use App\Services\NotificationDispatcher;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Task details')] class extends Component
{
    public Task $task;

    public string $status = '';

    public string $priority = '';

    public function mount(Task $task): void
    {
        Gate::authorize('view', $task);

        $this->task = $task->load(['business', 'project', 'board', 'column', 'assignees', 'assignedUser']);
        $this->status = $task->status->value;
        $this->priority = $task->priority->value;
    }

    /**
     * Update the task status and record the change.
     */
    public function updateStatus(): void
    {
        Gate::authorize('updateStatus', $this->task);

        $validated = $this->validate([
            'status' => ['required', Rule::enum(TaskStatus::class)],
        ]);

        $newStatus = TaskStatus::from($validated['status']);
        $oldStatus = $this->task->status;

        if ($oldStatus === $newStatus) {
            return;
        }

        $column = $this->task->board?->columns()
            ->where('maps_to', $newStatus->value)
            ->orderBy('position')
            ->first();

        $this->task->update([
            'status' => $newStatus,
            'board_column_id' => $column?->id ?? $this->task->board_column_id,
            'completed_at' => $newStatus->isCompleted() ? ($this->task->completed_at ?? now()) : null,
        ]);

        app(ActivityLogger::class)->log(
            $this->task,
            auth()->user(),
            $newStatus->isCompleted() ? 'completed' : 'status_changed',
            __(':name moved the task from :from to :to.', [
                'name' => auth()->user()->name,
                'from' => $oldStatus->label(),
                'to' => $newStatus->label(),
            ]),
            ['from' => $oldStatus->value, 'to' => $newStatus->value],
        );

        app(NotificationDispatcher::class)->statusChanged(
            $this->task,
            auth()->user(),
            $oldStatus->label(),
            $newStatus->label(),
        );

        $this->task->refresh()->load(['board', 'column']);
        $this->status = $this->task->status->value;

        $this->dispatch('task-updated', taskId: $this->task->id);

        Flux::toast(variant: 'success', text: __('Task status updated.'));
    }

    /**
     * Update the task priority.
     */
    public function updatePriority(): void
    {
        Gate::authorize('update', $this->task);

        $validated = $this->validate([
            'priority' => ['required', Rule::enum(TaskPriority::class)],
        ]);

        $newPriority = TaskPriority::from($validated['priority']);

        if ($this->task->priority === $newPriority) {
            return;
        }

        $oldPriority = $this->task->priority;

        $this->task->update(['priority' => $newPriority]);

        app(ActivityLogger::class)->log(
            $this->task,
            auth()->user(),
            'priority_changed',
            __(':name changed priority from :from to :to.', [
                'name' => auth()->user()->name,
                'from' => $oldPriority->label(),
                'to' => $newPriority->label(),
            ]),
            ['from' => $oldPriority->value, 'to' => $newPriority->value],
        );

        $this->dispatch('task-updated', taskId: $this->task->id);

        Flux::toast(variant: 'success', text: __('Task priority updated.'));
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <x-status-badge :status="$task->status" />
                <x-priority-badge :priority="$task->priority" />

                @if ($task->isOverdue())
                    <flux:badge color="red" size="sm">{{ __('Overdue') }}</flux:badge>
                @endif

                @if ($task->isDueSoon())
                    <flux:badge color="amber" size="sm">{{ __('Due soon') }}</flux:badge>
                @endif
            </div>

            <h2 class="mt-3 text-xl font-semibold tracking-tight text-zinc-900 dark:text-white">{{ $task->title }}</h2>

            <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                <span>{{ $task->business?->name }}</span>
                <span class="text-zinc-300 dark:text-zinc-600">/</span>
                <a href="{{ route('projects.show', $task->project) }}" wire:navigate class="hover:text-brand-600 dark:hover:text-brand-300">{{ $task->project->name }}</a>

                @if ($task->board)
                    <span class="text-zinc-300 dark:text-zinc-600">/</span>
                    <a href="{{ route('boards.show', $task->board) }}" wire:navigate class="hover:text-brand-600 dark:hover:text-brand-300">{{ $task->board->name }}</a>
                @endif
            </p>
        </div>

        @if (auth()->user()->can('update', $task))
            <flux:button :href="route('tasks.edit', $task)" variant="primary" size="sm" icon="pencil" wire:navigate>
                {{ __('Edit task') }}
            </flux:button>
        @endif
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="rounded-2xl border border-zinc-100 bg-zinc-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03]">
            <p class="tf-label">{{ __('Assignees') }}</p>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                @forelse ($task->assignees as $assignee)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white px-2 py-1 text-xs font-medium text-zinc-700 ring-1 ring-zinc-200 dark:bg-white/10 dark:text-zinc-200 dark:ring-white/10">
                        <flux:avatar :initials="$assignee->initials()" size="xs" />
                        {{ $assignee->name }}
                    </span>
                @empty
                    <span class="text-sm text-zinc-400 dark:text-zinc-500">{{ __('Unassigned') }}</span>
                @endforelse
            </div>
        </div>

        <div class="rounded-2xl border border-zinc-100 bg-zinc-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03]">
            <p class="tf-label">{{ __('Schedule') }}</p>
            <div class="mt-2 space-y-1.5 text-sm text-zinc-600 dark:text-zinc-300">
                <p class="flex items-center gap-2">
                    <flux:icon name="play" variant="micro" class="size-3.5 text-zinc-400" />
                    {{ $task->start_date?->format('M j, Y') ?? __('No start date') }}
                </p>
                <p @class([
                    'flex items-center gap-2',
                    'font-semibold text-red-600 dark:text-red-400' => $task->isOverdue(),
                ])>
                    <flux:icon name="flag" variant="micro" class="size-3.5 text-zinc-400" />
                    {{ $task->due_date?->format('M j, Y') ?? __('No due date') }}
                </p>
            </div>
        </div>
    </div>

    @if ($task->description)
        <div class="rounded-2xl border border-zinc-100 bg-white p-4 dark:border-white/5 dark:bg-zinc-900">
            <p class="tf-label">{{ __('Description') }}</p>
            <p class="mt-2 whitespace-pre-line text-sm leading-6 text-zinc-600 dark:text-zinc-300">{{ $task->description }}</p>
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2">
        @can('updateStatus', $task)
            <form wire:submit="updateStatus" class="rounded-2xl border border-zinc-100 bg-white p-4 dark:border-white/5 dark:bg-zinc-900">
                <flux:select wire:model="status" :label="__('Status')" required>
                    @foreach (TaskStatus::cases() as $taskStatus)
                        <flux:select.option :value="$taskStatus->value">{{ $taskStatus->label() }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:button type="submit" variant="primary" size="sm" class="mt-3 w-full" data-test="update-task-status-button">
                    {{ __('Save status') }}
                </flux:button>
            </form>
        @endcan

        @can('update', $task)
            <form wire:submit="updatePriority" class="rounded-2xl border border-zinc-100 bg-white p-4 dark:border-white/5 dark:bg-zinc-900">
                <flux:select wire:model="priority" :label="__('Priority')" required>
                    @foreach (TaskPriority::cases() as $taskPriority)
                        <flux:select.option :value="$taskPriority->value">{{ $taskPriority->label() }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:button type="submit" variant="primary" size="sm" class="mt-3 w-full">
                    {{ __('Save priority') }}
                </flux:button>
            </form>
        @endcan
    </div>

    <livewire:pages::collaboration.feed
        subject-type="task"
        :subject-id="$task->id"
        :key="'task-feed-'.$task->id"
    />
</div>
