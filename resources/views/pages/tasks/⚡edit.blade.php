<?php

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Edit Task')] class extends Component
{
    public Task $taskModel;

    public string $title = '';

    public string $description = '';

    public string $project_id = '';

    public string $assigned_user_id = '';

    public string $status = 'pending';

    public string $due_date = '';

    public function mount(Task $task): void
    {
        Gate::authorize('update', $task);

        $this->taskModel = $task;
        $this->title = $task->title;
        $this->description = $task->description ?? '';
        $this->project_id = (string) $task->project_id;
        $this->assigned_user_id = (string) $task->assigned_user_id;
        $this->status = $task->status->value;
        $this->due_date = $task->due_date?->toDateString() ?? '';
    }

    /**
     * Get the projects a task can belong to.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Project>
     */
    #[Computed]
    public function projects()
    {
        return Project::query()->orderBy('name')->get();
    }

    /**
     * Get the users who can be assigned a task.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function users()
    {
        return User::query()
            ->where(function ($query): void {
                $query->where('is_active', true)
                    ->orWhere('id', $this->taskModel->assigned_user_id);
            })
            ->orderBy('name')
            ->get();
    }

    public function save(): void
    {
        Gate::authorize('update', $this->taskModel);

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'project_id' => ['required', 'integer', Rule::exists('projects', 'id')],
            'assigned_user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'due_date' => ['nullable', 'date'],
        ]);

        $isCompleted = TaskStatus::from($validated['status'])->isCompleted();

        $validated['completed_at'] = $isCompleted
            ? ($this->taskModel->completed_at ?? now())
            : null;

        DB::transaction(function () use ($validated): void {
            $task = Task::whereKey($this->taskModel->id)->lockForUpdate()->firstOrFail();

            $task->update($validated);

            $this->taskModel = $task;
        });

        Flux::toast(variant: 'success', text: __('Task updated.'));
    }

    public function deleteTask(): void
    {
        Gate::authorize('delete', $this->taskModel);

        $title = $this->taskModel->title;

        $this->taskModel->delete();

        $this->dispatch('close-modal', name: 'confirm-task-deletion');

        Flux::toast(variant: 'success', text: __('Task ":title" deleted.', ['title' => $title]));

        $this->redirectRoute('tasks.index', navigate: true);
    }
}; ?>

<div class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header
        :title="__('Edit Task')"
        :description="__('Update the details, assignment and progress for :title.', ['title' => $taskModel->title])"
    >
        <x-slot:actions>
            <flux:button :href="route('tasks.show', $taskModel)" variant="ghost" icon="eye" wire:navigate>
                {{ __('View Task') }}
            </flux:button>

            <flux:button :href="route('tasks.index')" variant="ghost" wire:navigate>
                {{ __('Back to Tasks') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <form wire:submit="save" class="tf-form-card">
        <div class="flex items-center gap-3">
            <span class="tf-icon-tile-brand">
                <flux:icon name="clipboard-document-list" variant="micro" class="size-5" />
            </span>
            <div>
                <p class="tf-eyebrow">{{ __('Task details') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Update the work item, assignment and progress.') }}</p>
            </div>
        </div>

        <flux:input wire:model="title" :label="__('Task Title')" type="text" required />

        <flux:textarea wire:model="description" :label="__('Description')" rows="4" />

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:select wire:model="project_id" :label="__('Project')" required>
                @foreach ($this->projects as $project)
                    <flux:select.option :value="$project->id">{{ $project->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="assigned_user_id" :label="__('Assign To')" required>
                @foreach ($this->users as $user)
                    <flux:select.option :value="$user->id">{{ $user->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="status" :label="__('Status')" required>
                @foreach (TaskStatus::cases() as $taskStatus)
                    <flux:select.option :value="$taskStatus->value">{{ $taskStatus->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:input wire:model="due_date" :label="__('Due Date')" type="date" />
        </div>

        @if ($taskModel->completed_at)
            <flux:text class="text-sm">
                {{ __('Completed on :date', ['date' => $taskModel->completed_at->format('M j, Y g:ia')]) }}
            </flux:text>
        @endif

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        <div class="flex items-center justify-end gap-2">
            <flux:button :href="route('tasks.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>

            <flux:button type="submit" variant="primary" data-test="update-task-button">
                {{ __('Save Changes') }}
            </flux:button>
        </div>
    </form>

    <section class="tf-danger-zone">
        <div class="flex items-start gap-3">
            <span class="tf-icon-tile-red">
                <flux:icon name="exclamation-triangle" variant="micro" class="size-5" />
            </span>
            <div>
                <flux:heading size="lg" level="2">{{ __('Danger Zone') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Deleting this task cannot be undone.') }}</flux:text>
            </div>
        </div>

        <div class="mt-4">
            <flux:modal.trigger name="confirm-task-deletion">
                <flux:button
                    variant="danger"
                    icon="trash"
                    x-data=""
                    x-on:click.prevent="$dispatch('open-modal', 'confirm-task-deletion')"
                    data-test="delete-task-button"
                >
                    {{ __('Delete Task') }}
                </flux:button>
            </flux:modal.trigger>
        </div>
    </section>

    <flux:modal name="confirm-task-deletion" focusable class="max-w-lg">
        <form wire:submit="deleteTask" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete task') }}</flux:heading>
                <flux:subheading>
                    {{ __('Are you sure you want to delete :title? This action cannot be undone.', ['title' => $taskModel->title]) }}
                </flux:subheading>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>

                <flux:button variant="danger" type="submit" data-test="confirm-delete-task-button">
                    {{ __('Delete Task') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>
