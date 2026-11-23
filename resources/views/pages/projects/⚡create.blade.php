<?php

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Create Project')] class extends Component
{
    public string $name = '';

    public string $description = '';

    public string $owner_id = '';

    public string $start_date = '';

    public string $due_date = '';

    public string $status = 'planning';

    public function mount(): void
    {
        Gate::authorize('create', Project::class);

        $this->start_date = now()->toDateString();
        $this->due_date = now()->addMonth()->toDateString();
    }

    /**
     * Get the users who can own a project.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function owners()
    {
        return User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function save(): void
    {
        Gate::authorize('create', Project::class);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'owner_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'start_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:start_date'],
            'status' => ['required', Rule::enum(ProjectStatus::class)],
        ]);

        $project = Project::create($validated);

        Flux::toast(variant: 'success', text: __('Project ":name" created.', ['name' => $project->name]));

        $this->redirectRoute('projects.index', navigate: true);
    }
}; ?>

<div class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header :title="__('Create Project')" :description="__('Set up a project, assign an owner and define its timeline.')">
        <x-slot:actions>
            <flux:button :href="route('projects.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <form wire:submit="save" class="tf-form-card">
        <div class="flex items-center gap-3">
            <span class="tf-icon-tile-brand">
                <flux:icon name="folder" variant="micro" class="size-5" />
            </span>
            <div>
                <p class="tf-eyebrow">{{ __('Project details') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Give the project a name, an owner and a timeline.') }}</p>
            </div>
        </div>

        <flux:input wire:model="name" :label="__('Project Name')" type="text" required autofocus />

        <flux:textarea wire:model="description" :label="__('Description')" rows="4" :placeholder="__('What is this project about?')" />

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:select wire:model="owner_id" :label="__('Project Owner')" required>
                <flux:select.option value="">{{ __('Select an owner') }}</flux:select.option>
                @foreach ($this->owners as $owner)
                    <flux:select.option :value="$owner->id">{{ $owner->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="status" :label="__('Status')" required>
                @foreach (ProjectStatus::cases() as $projectStatus)
                    <flux:select.option :value="$projectStatus->value">{{ $projectStatus->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:input wire:model="start_date" :label="__('Start Date')" type="date" required />

            <flux:input wire:model="due_date" :label="__('Due Date')" type="date" required />
        </div>

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        <div class="flex items-center justify-end gap-2">
            <flux:button :href="route('projects.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>

            <flux:button type="submit" variant="primary" data-test="create-project-button">
                {{ __('Create Project') }}
            </flux:button>
        </div>
    </form>
</div>
