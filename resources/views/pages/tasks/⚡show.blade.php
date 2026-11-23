<?php

use App\Enums\TaskStatus;
use App\Models\Task;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Task Details')] class extends Component
{
    public Task $taskModel;

    public string $status = '';

    public function mount(Task $task): void
    {
        Gate::authorize('view', $task);

        $this->taskModel = $task->load(['project', 'assignedUser']);
        $this->status = $task->status->value;
    }

    public function updateStatus(): void
    {
        Gate::authorize('updateStatus', $this->taskModel);

        $validated = $this->validate([
            'status' => ['required', Rule::enum(TaskStatus::class)],
        ]);

        $isCompleted = TaskStatus::from($validated['status'])->isCompleted();

        $this->taskModel->update([
            'status' => $validated['status'],
            'completed_at' => $isCompleted ? ($this->taskModel->completed_at ?? now()) : null,
        ]);

        $this->taskModel->refresh();

        Flux::toast(variant: 'success', text: __('Task status updated.'));
    }
}; ?>

<div class="mx-auto w-full max-w-5xl space-y-6">
    <x-page-header :title="$taskModel->title" :description="$taskModel->project->name">
        <x-slot:actions>
            @if (auth()->user()->can('update', $taskModel))
                <flux:button :href="route('tasks.edit', $taskModel)" variant="primary" icon="pencil" wire:navigate>
                    {{ __('Edit Task') }}
                </flux:button>
            @endif

            <flux:button
                :href="auth()->user()->isAdmin() ? route('tasks.index') : route('my-tasks.index')"
                variant="ghost"
                icon="arrow-left"
                wire:navigate
            >
                {{ __('Back') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="space-y-6 lg:col-span-2">
            <div class="tf-panel">
                <div class="tf-panel-header">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-status-badge :status="$taskModel->status" />

                        @if ($taskModel->isOverdue())
                            <flux:badge color="red" size="sm">{{ __('Overdue') }}</flux:badge>
                        @endif
                    </div>

                    <span class="inline-flex items-center gap-1.5 text-xs font-medium text-zinc-400 dark:text-zinc-500">
                        <flux:icon name="calendar-days" variant="micro" class="size-4" />
                        {{ $taskModel->due_date?->format('M j, Y') ?? __('No due date') }}
                    </span>
                </div>

                <div class="tf-panel-body">
                    <div class="flex items-center gap-2">
                        <span class="tf-icon-tile-brand size-8">
                            <flux:icon name="document-text" variant="micro" class="size-4" />
                        </span>
                        <flux:heading size="lg" level="2">{{ __('Description') }}</flux:heading>
                    </div>

                    @if ($taskModel->description)
                        <p class="mt-4 whitespace-pre-line text-sm leading-6 text-zinc-600 dark:text-zinc-300">{{ $taskModel->description }}</p>
                    @else
                        <flux:text class="mt-4">{{ __('No description was provided for this task.') }}</flux:text>
                    @endif
                </div>
            </div>

            @can('updateStatus', $taskModel)
                <div class="tf-panel">
                    <div class="tf-panel-header">
                        <div class="flex items-center gap-3">
                            <span class="tf-icon-tile-mint size-9">
                                <flux:icon name="arrow-path" variant="micro" class="size-4.5" />
                            </span>
                            <div>
                                <flux:heading size="sm" level="2">{{ __('Update Status') }}</flux:heading>
                                <flux:text class="text-sm">{{ __('Change the progress of this task.') }}</flux:text>
                            </div>
                        </div>
                    </div>

                    <form wire:submit="updateStatus" class="tf-panel-body flex flex-col gap-3 sm:flex-row sm:items-end">
                        <flux:select wire:model="status" :label="__('Status')" class="sm:max-w-xs" required>
                            @foreach (TaskStatus::cases() as $taskStatus)
                                <flux:select.option :value="$taskStatus->value">{{ $taskStatus->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:button type="submit" variant="primary" data-test="update-task-status-button">
                            {{ __('Save Status') }}
                        </flux:button>
                    </form>
                </div>
            @endcan
        </section>

        <aside class="space-y-4">
            <div class="tf-panel">
                <div class="tf-panel-header">
                    <div class="flex items-center gap-2">
                        <span class="tf-icon-tile size-8">
                            <flux:icon name="information-circle" variant="micro" class="size-4" />
                        </span>
                        <flux:heading size="lg" level="2">{{ __('Details') }}</flux:heading>
                    </div>
                </div>

                <dl class="divide-y divide-zinc-100 dark:divide-white/5">
                    <div class="flex items-start justify-between gap-4 px-5 py-3.5">
                        <dt class="tf-label">{{ __('Project') }}</dt>
                        <dd class="text-end text-sm font-semibold text-zinc-900 dark:text-white">{{ $taskModel->project->name }}</dd>
                    </div>

                    <div class="flex items-start justify-between gap-4 px-5 py-3.5">
                        <dt class="tf-label">{{ __('Assigned To') }}</dt>
                        <dd class="flex items-center gap-2 text-end text-sm font-semibold text-zinc-900 dark:text-white">
                            @if ($taskModel->assignedUser)
                                <flux:avatar :initials="$taskModel->assignedUser->initials()" size="xs" />
                                {{ $taskModel->assignedUser->name }}
                            @else
                                {{ __('Unassigned') }}
                            @endif
                        </dd>
                    </div>

                    <div class="flex items-start justify-between gap-4 px-5 py-3.5">
                        <dt class="tf-label">{{ __('Due Date') }}</dt>
                        <dd @class([
                            'text-end text-sm font-semibold',
                            'text-red-600 dark:text-red-400' => $taskModel->isOverdue(),
                            'text-zinc-900 dark:text-white' => ! $taskModel->isOverdue(),
                        ])>
                            {{ $taskModel->due_date?->format('M j, Y') ?? __('No due date') }}
                        </dd>
                    </div>

                    <div class="flex items-start justify-between gap-4 px-5 py-3.5">
                        <dt class="tf-label">{{ __('Completed') }}</dt>
                        <dd class="text-end text-sm font-semibold text-zinc-900 dark:text-white">
                            {{ $taskModel->completed_at?->format('M j, Y g:ia') ?? __('Not completed') }}
                        </dd>
                    </div>

                    <div class="flex items-start justify-between gap-4 px-5 py-3.5">
                        <dt class="tf-label">{{ __('Created') }}</dt>
                        <dd class="text-end text-sm font-semibold text-zinc-900 dark:text-white">{{ $taskModel->created_at?->format('M j, Y') }}</dd>
                    </div>
                </dl>
            </div>

            <div class="rounded-2xl border border-brand-100 bg-gradient-to-br from-brand-50 to-mint-50/60 p-5 dark:border-brand-500/20 dark:from-brand-500/10 dark:to-mint-500/5">
                <div class="flex items-center gap-2">
                    <span class="flex size-7 items-center justify-center rounded-lg bg-white/80 text-brand-600 shadow-xs dark:bg-white/10 dark:text-brand-300">
                        <flux:icon name="sparkles" variant="micro" class="size-4" />
                    </span>
                    <p class="text-[11px] font-semibold text-brand-800 dark:text-brand-200">{{ __('Flow tip') }}</p>
                </div>
                <p class="mt-2 text-xs leading-5 text-brand-700/70 dark:text-brand-200/70">
                    {{ __('Move this task across the board to keep status updates quick and visible.') }}
                </p>
            </div>
        </aside>
    </div>
</div>
