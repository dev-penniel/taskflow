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
use Livewire\Component;

new #[Title('Create Task')] class extends Component
{
    public string $title = '';

    public string $description = '';

    public string $project_id = '';

    public string $assigned_user_id = '';

    public string $status = 'pending';

    public string $due_date = '';

    public function mount(): void
    {
        Gate::authorize('create', Task::class);

        $this->due_date = now()->addWeek()->toDateString();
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
     * Get the active users who can be assigned a task.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function users()
    {
        return User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function save(): void
    {
        Gate::authorize('create', Task::class);

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'project_id' => ['required', 'integer', Rule::exists('projects', 'id')],
            'assigned_user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'due_date' => ['nullable', 'date'],
        ]);

        $validated['completed_at'] = TaskStatus::from($validated['status'])->isCompleted() ? now() : null;

        $task = Task::create($validated);

        Flux::toast(variant: 'success', text: __('Task ":title" created.', ['title' => $task->title]));

        $this->redirectRoute('tasks.index', navigate: true);
    }
}; ?>

<div class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header :title="__('Create Task')" :description="__('Create a task, assign it to a teammate and set a deadline.')">
        <x-slot:actions>
            <flux:button :href="route('tasks.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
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
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Give the work a clear title, owner and deadline.') }}</p>
            </div>
        </div>

        <flux:input wire:model="title" :label="__('Task Title')" type="text" required autofocus />

        <flux:textarea wire:model="description" :label="__('Description')" rows="4" :placeholder="__('Describe what needs to be done.')" />

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:select wire:model="project_id" :label="__('Project')" required>
                <flux:select.option value="">{{ __('Select a project') }}</flux:select.option>
                @foreach ($this->projects as $project)
                    <flux:select.option :value="$project->id">{{ $project->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="assigned_user_id" :label="__('Assign To')" required>
                <flux:select.option value="">{{ __('Select a user') }}</flux:select.option>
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

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        <div class="flex items-center justify-end gap-2">
            <flux:button :href="route('tasks.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>

            <flux:button type="submit" variant="primary" data-test="create-task-button">
                {{ __('Create Task') }}
            </flux:button>
        </div>
    </form>
</div>
