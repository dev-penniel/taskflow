<?php

use App\Enums\BusinessRole;
use App\Enums\MemberRole;
use App\Enums\ProjectStatus;
use App\Models\Business;
use App\Models\Project;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Support\BusinessContext;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Create Project')] class extends Component
{
    public string $business_id = '';

    public string $name = '';

    public string $description = '';

    public string $owner_id = '';

    public string $start_date = '';

    public string $due_date = '';

    public string $status = 'planning';

    public function mount(): void
    {
        Gate::authorize('create', Project::class);

        $this->business_id = (string) (app(BusinessContext::class)->id() ?? '');
        $this->start_date = now()->toDateString();
        $this->due_date = now()->addMonth()->toDateString();
    }

    /**
     * Get the businesses in which the user can create projects.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Business>
     */
    #[Computed]
    public function businesses()
    {
        return Business::query()
            ->accessibleBy(auth()->user())
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->filter(fn (Business $business) => $business->canCreateProjects(auth()->user()))
            ->values();
    }

    /**
     * Get the users who can own a project.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function owners()
    {
        if (auth()->user()->isAdmin()) {
            return User::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get();
        }

        if ($this->business_id === '') {
            return User::query()->whereRaw('1 = 0')->get();
        }

        return User::query()
            ->where('is_active', true)
            ->whereHas('businesses', fn ($query) => $query
                ->where('businesses.id', $this->business_id)
                ->where('business_user.is_active', true))
            ->orderBy('name')
            ->get();
    }

    public function updatedBusinessId(): void
    {
        unset($this->owners);
    }

    public function save(): void
    {
        Gate::authorize('create', Project::class);

        $business = $this->resolveBusiness();

        abort_unless($business->canCreateProjects(auth()->user()), 403);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'owner_id' => ['required', 'integer', Rule::in($this->owners->pluck('id')->all())],
            'start_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:start_date'],
            'status' => ['required', Rule::enum(ProjectStatus::class)],
        ]);

        $project = DB::transaction(function () use ($validated, $business): Project {
            $project = Project::create([
                ...$validated,
                'business_id' => $business->id,
            ]);

            $business->members()->syncWithoutDetaching([
                $project->owner_id => [
                    'role' => BusinessRole::Member->value,
                    'is_active' => true,
                ],
            ]);

            $project->members()->syncWithoutDetaching([
                $project->owner_id => ['role' => MemberRole::Manager->value],
            ]);

            return $project;
        });

        if ($project->owner_id !== auth()->id()) {
            app(NotificationDispatcher::class)->projectMemberAdded($project, auth()->user(), $project->owner);
        }

        Flux::toast(variant: 'success', text: __('Project ":name" created.', ['name' => $project->name]));

        $this->redirectRoute('projects.show', $project, navigate: true);
    }

    /**
     * Resolve the selected business, creating a default workspace for administrators.
     */
    protected function resolveBusiness(): Business
    {
        if ($this->business_id !== '') {
            $business = Business::query()
                ->accessibleBy(auth()->user())
                ->whereKey($this->business_id)
                ->first();

            abort_if($business === null, 403);

            return $business;
        }

        $business = Business::query()
            ->accessibleBy(auth()->user())
            ->where('status', 'active')
            ->orderBy('name')
            ->first();

        if ($business !== null) {
            $this->business_id = (string) $business->id;

            return $business;
        }

        abort_unless(auth()->user()->isAdmin(), 403);

        $business = Business::create([
            'name' => 'TaskFlow Workspace',
            'description' => 'Default workspace for your projects.',
            'status' => 'active',
            'created_by' => auth()->id(),
        ]);

        $business->members()->attach(auth()->id(), [
            'role' => BusinessRole::BusinessAdmin->value,
            'is_active' => true,
        ]);

        $this->business_id = (string) $business->id;

        return $business;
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

    <form wire:submit="save" class="tf-form-card" data-tutorial="project-form">
        <div class="flex items-center gap-3">
            <span class="tf-icon-tile-brand">
                <flux:icon name="folder" variant="micro" class="size-5" />
            </span>
            <div>
                <p class="tf-eyebrow">{{ __('Project details') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Give the project a name, an owner and a timeline.') }}</p>
            </div>
        </div>

        @if ($this->businesses->isNotEmpty())
            <flux:select wire:model="business_id" :label="__('Business')" required>
                @foreach ($this->businesses as $business)
                    <flux:select.option :value="$business->id">{{ $business->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif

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
