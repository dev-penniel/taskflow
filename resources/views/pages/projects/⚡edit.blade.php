<?php

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Edit Project')] class extends Component
{
    public Project $projectModel;

    public string $name = '';

    public string $description = '';

    public string $owner_id = '';

    public string $start_date = '';

    public string $due_date = '';

    public string $status = 'planning';

    public function mount(Project $project): void
    {
        Gate::authorize('update', $project);

        $this->projectModel = $project;
        $this->name = $project->name;
        $this->description = $project->description ?? '';
        $this->owner_id = (string) $project->owner_id;
        $this->start_date = $project->start_date->toDateString();
        $this->due_date = $project->due_date->toDateString();
        $this->status = $project->status->value;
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
            ->where(function ($query): void {
                $query->where('is_active', true)
                    ->orWhere('id', $this->projectModel->owner_id);
            })
            ->orderBy('name')
            ->get();
    }

    public function save(): void
    {
        Gate::authorize('update', $this->projectModel);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'owner_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'start_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:start_date'],
            'status' => ['required', Rule::enum(ProjectStatus::class)],
        ]);

        DB::transaction(function () use ($validated): void {
            $project = Project::whereKey($this->projectModel->id)->lockForUpdate()->firstOrFail();

            $project->update($validated);

            $this->projectModel = $project;
        });

        Flux::toast(variant: 'success', text: __('Project updated.'));
    }

    public function deleteProject(): void
    {
        Gate::authorize('delete', $this->projectModel);

        $name = $this->projectModel->name;

        $this->projectModel->delete();

        $this->dispatch('close-modal', name: 'confirm-project-deletion');

        Flux::toast(variant: 'success', text: __('Project ":name" deleted.', ['name' => $name]));

        $this->redirectRoute('projects.index', navigate: true);
    }
}; ?>

<div class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header
        :title="__('Edit Project')"
        :description="__('Update the details, ownership and timeline for :name.', ['name' => $projectModel->name])"
    >
        <x-slot:actions>
            <flux:button :href="route('projects.index')" variant="ghost" wire:navigate>
                {{ __('Back to Projects') }}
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
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Update the name, ownership and schedule for this project.') }}</p>
            </div>
        </div>

        <flux:input wire:model="name" :label="__('Project Name')" type="text" required />

        <flux:textarea wire:model="description" :label="__('Description')" rows="4" />

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:select wire:model="owner_id" :label="__('Project Owner')" required>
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

            <flux:button type="submit" variant="primary" data-test="update-project-button">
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
                <flux:text class="mt-1">
                    {{ __('Deleting this project also deletes all of its tasks. This action cannot be undone.') }}
                </flux:text>
            </div>
        </div>

        <div class="mt-4">
            <flux:modal.trigger name="confirm-project-deletion">
                <flux:button
                    variant="danger"
                    icon="trash"
                    x-data=""
                    x-on:click.prevent="$dispatch('open-modal', 'confirm-project-deletion')"
                    data-test="delete-project-button"
                >
                    {{ __('Delete Project') }}
                </flux:button>
            </flux:modal.trigger>
        </div>
    </section>

    <flux:modal name="confirm-project-deletion" focusable class="max-w-lg">
        <form wire:submit="deleteProject" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete project') }}</flux:heading>
                <flux:subheading>
                    {{ __('Are you sure you want to delete :name and all of its tasks? This action cannot be undone.', ['name' => $projectModel->name]) }}
                </flux:subheading>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>

                <flux:button variant="danger" type="submit" data-test="confirm-delete-project-button">
                    {{ __('Delete Project') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>
