<?php

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Support\BusinessContext;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Projects')] class extends Component
{
    use WithPagination;

    #[Url(history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $status = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Project::class);
    }

    /**
     * Get the filtered list of projects.
     *
     * @return \Illuminate\Pagination\LengthAwarePaginator<int, Project>
     */
    #[Computed]
    public function projects()
    {
        return Project::query()
            ->visibleTo(auth()->user())
            ->with(['owner', 'business'])
            ->withCount([
                'tasks',
                'tasks as completed_tasks_count' => fn ($query) => $query->where('status', TaskStatus::Completed->value),
            ])
            ->when($this->search !== '', fn ($query) => $query->where('name', 'like', '%'.$this->search.'%'))
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when(app(BusinessContext::class)->id(), fn ($query, $businessId) => $query->where('business_id', $businessId))
            ->latest()
            ->paginate(10);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status');
        $this->resetPage();
    }
}; ?>

<div class="space-y-6">
    <x-page-header :title="__('Projects')" :description="__('Plan, track and monitor the projects in your organization.')">
        <x-slot:actions>
            @can('create', Project::class)
                <flux:button :href="route('projects.create')" variant="primary" icon="plus" wire:navigate>
                    {{ __('New Project') }}
                </flux:button>
            @endcan
            <x-help-link help-key="projects" />
        </x-slot:actions>
    </x-page-header>

    <div class="tf-filter-bar" data-tutorial="projects-filters">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            :placeholder="__('Search projects...')"
            class="lg:max-w-sm"
            clearable
        />

        <flux:select wire:model.live="status" class="lg:w-48">
            <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
            @foreach (ProjectStatus::cases() as $projectStatus)
                <flux:select.option :value="$projectStatus->value">{{ $projectStatus->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        @if ($search !== '' || $status !== '')
            <flux:button wire:click="clearFilters" variant="ghost" size="sm" icon="x-mark">
                {{ __('Clear filters') }}
            </flux:button>
        @endif

        <span class="text-xs font-medium text-zinc-400 lg:ms-auto dark:text-zinc-500">
            {{ trans_choice(':count project|:count projects', $this->projects->total()) }}
        </span>
    </div>

    <div class="tf-panel" data-tutorial="projects-list">
        <div class="tf-panel-header">
            <div>
                <p class="tf-eyebrow">{{ __('Portfolio') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Every initiative, owner and timeline in one view.') }}</p>
            </div>

            <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-3 py-1 text-[11px] font-semibold text-brand-700 ring-1 ring-brand-100 ring-inset dark:bg-brand-500/10 dark:text-brand-200 dark:ring-brand-500/20">
                <flux:icon name="folder" variant="micro" class="size-3.5" />
                {{ trans_choice(':count project|:count projects', $this->projects->total()) }}
            </span>
        </div>

        @if ($this->projects->isEmpty())
            <div class="p-5">
                <x-empty-state
                    icon="folder"
                    :heading="__('No projects found')"
                    :description="$search !== '' || $status !== ''
                        ? __('Try adjusting your search or filters.')
                        : __('Create your first project to start organizing tasks.')"
                >
                    @if ($search === '' && $status === '')
                        @can('create', Project::class)
                            <x-slot:action>
                                <flux:button :href="route('projects.create')" variant="primary" size="sm" icon="plus" wire:navigate>
                                    {{ __('Create Project') }}
                                </flux:button>
                            </x-slot:action>
                        @endcan
                    @endif
                </x-empty-state>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="tf-table min-w-[900px]">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Project') }}</th>
                            <th scope="col">{{ __('Business') }}</th>
                            <th scope="col">{{ __('Owner') }}</th>
                            <th scope="col">{{ __('Status') }}</th>
                            <th scope="col">{{ __('Timeline') }}</th>
                            <th scope="col">{{ __('Progress') }}</th>
                            <th scope="col" class="text-end">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->projects as $project)
                            @php($progress = $project->tasks_count > 0 ? (int) round(($project->completed_tasks_count / $project->tasks_count) * 100) : 0)

                            <tr wire:key="project-{{ $project->id }}">
                                <td>
                                    <div class="flex items-center gap-3">
                                        <span class="tf-icon-tile-brand size-9">
                                            <flux:icon name="folder" variant="micro" class="size-4.5" />
                                        </span>

                                        <div class="min-w-0">
                                            <span class="block truncate font-semibold text-zinc-900 dark:text-white">{{ $project->name }}</span>
                                            <flux:text class="mt-1 line-clamp-1 max-w-xs text-sm">
                                                {{ $project->description ?: __('No description') }}
                                            </flux:text>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="inline-flex items-center gap-2 text-zinc-600 dark:text-zinc-300">
                                        <flux:icon name="building-office" variant="micro" class="size-4 text-zinc-400" />
                                        {{ $project->business?->name ?? __('Unassigned') }}
                                    </span>
                                </td>
                                <td>
                                    <span class="inline-flex items-center gap-2 text-zinc-600 dark:text-zinc-300">
                                        <flux:avatar :initials="$project->owner->initials()" size="xs" class="ring-2 ring-white dark:ring-zinc-900" />
                                        {{ $project->owner->name }}
                                    </span>
                                </td>
                                <td>
                                    <x-status-badge :status="$project->status" />
                                </td>
                                <td>
                                    <div class="space-y-1">
                                        <flux:text class="flex items-center gap-1.5 text-sm">
                                            <flux:icon name="play" variant="micro" class="size-3.5 text-zinc-400" />
                                            {{ $project->start_date->format('M j, Y') }}
                                        </flux:text>
                                        <flux:text class="flex items-center gap-1.5 text-sm">
                                            <flux:icon name="flag" variant="micro" class="size-3.5 text-zinc-400" />
                                            {{ __('Due :date', ['date' => $project->due_date->format('M j, Y')]) }}
                                        </flux:text>
                                    </div>
                                </td>
                                <td>
                                    <div class="flex items-center gap-2.5">
                                        <div class="tf-progress w-24">
                                            <div style="width: {{ $progress }}%"></div>
                                        </div>
                                        <flux:text class="text-sm font-semibold">{{ $progress }}%</flux:text>
                                    </div>
                                </td>
                                <td class="text-end">
                                    <div class="flex items-center justify-end gap-1">
                                        <flux:button :href="route('projects.show', $project)" variant="ghost" size="sm" icon="eye" wire:navigate>
                                            {{ __('View') }}
                                        </flux:button>

                                        @can('update', $project)
                                            <flux:button :href="route('projects.edit', $project)" variant="ghost" size="sm" icon="pencil" wire:navigate>
                                                {{ __('Edit') }}
                                            </flux:button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="tf-panel-footer">
                {{ $this->projects->links() }}
            </div>
        @endif
    </div>
</div>
