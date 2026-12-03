<?php

use App\Enums\BoardStatus;
use App\Models\Board;
use App\Models\Project;
use App\Support\BusinessContext;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Boards')] class extends Component
{
    use WithPagination;

    #[Url(history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $status = '';

    #[Url(history: true)]
    public string $project = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Board::class);
    }

    /**
     * Get the filtered boards the user may access.
     *
     * @return \Illuminate\Pagination\LengthAwarePaginator<int, Board>
     */
    #[Computed]
    public function boards()
    {
        return Board::query()
            ->visibleTo(auth()->user())
            ->with(['business', 'project', 'members'])
            ->withCount([
                'tasks',
                'tasks as completed_tasks_count' => fn ($query) => $query->where('status', 'completed'),
            ])
            ->when($this->search !== '', fn ($query) => $query->where('name', 'like', '%'.$this->search.'%'))
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when($this->project !== '', fn ($query) => $query->where('project_id', $this->project))
            ->when(app(BusinessContext::class)->id(), fn ($query, $businessId) => $query->where('business_id', $businessId))
            ->orderByRaw('due_date IS NULL')
            ->orderBy('due_date')
            ->orderBy('name')
            ->paginate(12);
    }

    /**
     * Get the projects available for filtering.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Project>
     */
    #[Computed]
    public function projects()
    {
        return Project::query()
            ->visibleTo(auth()->user())
            ->orderBy('name')
            ->get();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedProject(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'project');
        $this->resetPage();
    }
}; ?>

<div class="space-y-6">
    <x-page-header :title="__('Boards')" :description="__('Workflow boards across your projects, with live progress and deadlines.')">
        <x-slot:actions>
            @can('create', Board::class)
                <flux:button :href="route('boards.create')" variant="primary" icon="plus" wire:navigate>
                    {{ __('New Board') }}
                </flux:button>
            @endcan
            <x-help-link help-key="boards" />
        </x-slot:actions>
    </x-page-header>

    <div class="tf-filter-bar">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            :placeholder="__('Search boards...')"
            class="lg:max-w-xs"
            clearable
        />

        <flux:select wire:model.live="project" class="lg:w-52">
            <flux:select.option value="">{{ __('All projects') }}</flux:select.option>
            @foreach ($this->projects as $projectOption)
                <flux:select.option :value="$projectOption->id">{{ $projectOption->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="status" class="lg:w-44">
            <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
            @foreach (BoardStatus::cases() as $boardStatus)
                <flux:select.option :value="$boardStatus->value">{{ $boardStatus->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        @if ($search !== '' || $status !== '' || $project !== '')
            <flux:button wire:click="clearFilters" variant="ghost" size="sm" icon="x-mark">
                {{ __('Clear filters') }}
            </flux:button>
        @endif

        <span class="text-xs font-medium text-zinc-400 lg:ms-auto dark:text-zinc-500">
            {{ trans_choice(':count board|:count boards', $this->boards->total()) }}
        </span>
    </div>

    @if ($this->boards->isEmpty())
        <div class="tf-panel p-5">
            <x-empty-state
                icon="view-columns"
                :heading="__('No boards found')"
                :description="$search !== '' || $status !== '' || $project !== ''
                    ? __('Try adjusting your search or filters.')
                    : __('Create a board inside a project to start tracking work.')"
            >
                @can('create', Board::class)
                    <x-slot:action>
                        <flux:button :href="route('boards.create')" variant="primary" size="sm" icon="plus" wire:navigate>
                            {{ __('Create Board') }}
                        </flux:button>
                    </x-slot:action>
                @endcan
            </x-empty-state>
        </div>
    @else
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3" data-tutorial="boards-list">
            @foreach ($this->boards as $board)
                @php($progress = $board->tasks_count > 0 ? (int) round(($board->completed_tasks_count / $board->tasks_count) * 100) : 0)

                <article wire:key="board-{{ $board->id }}" class="tf-panel flex flex-col">
                    <div class="tf-panel-body flex-1 space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <span class="tf-icon-tile-mint size-11">
                                <flux:icon name="view-columns" variant="micro" class="size-5" />
                            </span>

                            <div class="flex flex-wrap items-center justify-end gap-1.5">
                                @if ($board->isOverdue())
                                    <flux:badge color="red" size="sm">{{ __('Overdue') }}</flux:badge>
                                @endif
                                <flux:badge :color="$board->status->color()" size="sm">{{ $board->status->label() }}</flux:badge>
                            </div>
                        </div>

                        <div>
                            <a href="{{ route('boards.show', $board) }}" wire:navigate class="block truncate text-base font-semibold text-zinc-900 hover:text-brand-600 dark:text-white dark:hover:text-brand-300">
                                {{ $board->name }}
                            </a>
                            <p class="mt-1 flex items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400">
                                <flux:icon name="folder" variant="micro" class="size-3.5" />
                                {{ $board->project->name }}
                            </p>
                        </div>

                        <div class="flex items-center gap-2.5">
                            <div class="tf-progress flex-1">
                                <div style="width: {{ $progress }}%"></div>
                            </div>
                            <span class="text-xs font-semibold text-zinc-500 dark:text-zinc-400">{{ $progress }}%</span>
                        </div>

                        <div class="flex items-center justify-between gap-2 text-xs text-zinc-400 dark:text-zinc-500">
                            <span class="inline-flex items-center gap-1.5">
                                <flux:icon name="clipboard-document-list" variant="micro" class="size-3.5" />
                                {{ trans_choice(':count task|:count tasks', $board->tasks_count) }}
                            </span>

                            @if ($board->due_date)
                                <span @class([
                                    'inline-flex items-center gap-1.5',
                                    'font-semibold text-red-600 dark:text-red-400' => $board->isOverdue(),
                                ])>
                                    <flux:icon name="calendar-days" variant="micro" class="size-3.5" />
                                    {{ $board->due_date->format('M j, Y') }}
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2 border-t border-zinc-100 px-5 py-3 dark:border-white/5">
                        <x-assignee-stack :users="$board->members" :max="3" />

                        <div class="flex items-center gap-1">
                            <flux:button :href="route('boards.show', $board)" variant="primary" size="sm" icon="arrow-right">
                                {{ __('Open') }}
                            </flux:button>

                            @can('update', $board)
                                <flux:button :href="route('boards.edit', $board)" variant="ghost" size="sm" icon="pencil" wire:navigate />
                            @endcan
                        </div>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="tf-panel-footer">
            {{ $this->boards->links() }}
        </div>
    @endif
</div>
