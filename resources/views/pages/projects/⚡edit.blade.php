<?php

use App\Enums\BusinessRole;
use App\Enums\MemberRole;
use App\Enums\ProjectStatus;
use App\Models\Business;
use App\Models\Project;
use App\Models\User;
use App\Services\NotificationDispatcher;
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

    public string $business_id = '';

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
        $this->business_id = (string) $project->business_id;
        $this->name = $project->name;
        $this->description = $project->description ?? '';
        $this->owner_id = (string) $project->owner_id;
        $this->start_date = $project->start_date->toDateString();
        $this->due_date = $project->due_date->toDateString();
        $this->status = $project->status->value;
    }

    /**
     * Get the businesses the project can belong to.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Business>
     */
    #[Computed]
    public function businesses()
    {
        if (! auth()->user()->isAdmin()) {
            return Business::query()->whereKey($this->projectModel->business_id)->get();
        }

        return Business::query()->orderBy('name')->get();
    }

    /**
     * Get the users who can own a project.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function owners()
    {
        $query = User::query()
            ->where(function ($query): void {
                $query->where('is_active', true)
                    ->orWhere('id', $this->projectModel->owner_id);
            });

        if (! auth()->user()->isAdmin()) {
            $query->where(function ($query): void {
                $query->whereHas('businesses', fn ($members) => $members
                    ->where('businesses.id', $this->projectModel->business_id)
                    ->where('business_user.is_active', true))
                    ->orWhereKey($this->projectModel->owner_id);
            });
        }

        return $query->orderBy('name')->get();
    }

    public function updatedBusinessId(): void
    {
        unset($this->owners);
    }

    public function save(): void
    {
        Gate::authorize('update', $this->projectModel);

        $validated = $this->validate([
            'business_id' => ['required', 'integer', Rule::exists('businesses', 'id')],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'owner_id' => ['required', 'integer', Rule::in($this->owners->pluck('id')->all())],
            'start_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:start_date'],
            'status' => ['required', Rule::enum(ProjectStatus::class)],
        ]);

        if (! auth()->user()->isAdmin()) {
            $validated['business_id'] = $this->projectModel->business_id;
        }

        $previousOwnerId = $this->projectModel->owner_id;

        DB::transaction(function () use ($validated): void {
            $project = Project::whereKey($this->projectModel->id)->lockForUpdate()->firstOrFail();

            $isCompleted = ProjectStatus::from($validated['status'])->isCompleted();

            $project->update([
                ...$validated,
                'completed_at' => $isCompleted ? ($project->completed_at ?? now()) : null,
            ]);

            if ($project->business !== null) {
                $project->business->members()->syncWithoutDetaching([
                    $project->owner_id => [
                        'role' => BusinessRole::Member->value,
                        'is_active' => true,
                    ],
                ]);
            }

            $project->members()->syncWithoutDetaching([
                $project->owner_id => ['role' => MemberRole::Manager->value],
            ]);

            $this->projectModel = $project;
        });

        if ($previousOwnerId !== $this->projectModel->owner_id && $this->projectModel->owner_id !== auth()->id()) {
            app(NotificationDispatcher::class)->projectMemberAdded(
                $this->projectModel,
                auth()->user(),
                $this->projectModel->owner,
            );
        }

        Flux::toast(variant: 'success', text: __('Project updated.'));
    }

    public function archiveProject(): void
    {
        Gate::authorize('archive', $this->projectModel);

        $this->projectModel->update(['archived_at' => now()]);

        Flux::toast(variant: 'success', text: __('Project archived.'));
    }

    public function restoreProject(): void
    {
        Gate::authorize('archive', $this->projectModel);

        $this->projectModel->update(['archived_at' => null]);

        Flux::toast(variant: 'success', text: __('Project restored.'));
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
            <flux:button :href="route('projects.show', $projectModel)" variant="ghost" icon="eye" wire:navigate>
                {{ __('View Project') }}
            </flux:button>

            <flux:button :href="route('projects.index')" variant="ghost" wire:navigate>
                {{ __('Back to Projects') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    @if ($projectModel->isArchived())
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-200">
            {{ __('This project is archived. Restore it to continue active work.') }}
        </div>
    @endif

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

        @if ($this->businesses->count() > 1)
            <flux:select wire:model="business_id" :label="__('Business')" required>
                @foreach ($this->businesses as $business)
                    <flux:select.option :value="$business->id">{{ $business->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif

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
            @if ($projectModel->isArchived())
                <flux:button type="button" variant="ghost" icon="arrow-uturn-left" wire:click="restoreProject">
                    {{ __('Restore Project') }}
                </flux:button>
            @else
                <flux:button type="button" variant="ghost" icon="archive-box" wire:click="archiveProject">
                    {{ __('Archive Project') }}
                </flux:button>
            @endif

            <flux:button :href="route('projects.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>

            <flux:button type="submit" variant="primary" data-test="update-project-button">
                {{ __('Save Changes') }}
            </flux:button>
        </div>
    </form>

    @can('delete', $projectModel)
        <section class="tf-danger-zone">
            <div class="flex items-start gap-3">
                <span class="tf-icon-tile-red">
                    <flux:icon name="exclamation-triangle" variant="micro" class="size-5" />
                </span>
                <div>
                    <flux:heading size="lg" level="2">{{ __('Danger Zone') }}</flux:heading>
                    <flux:text class="mt-1">
                        {{ __('Deleting this project also deletes all of its boards and tasks. This action cannot be undone.') }}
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
                        {{ __('Are you sure you want to delete :name and all of its boards and tasks? This action cannot be undone.', ['name' => $projectModel->name]) }}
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
    @endcan
</div>
