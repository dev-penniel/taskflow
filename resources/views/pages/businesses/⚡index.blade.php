<?php

use App\Enums\BusinessStatus;
use App\Models\Business;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Businesses')] class extends Component
{
    use WithPagination;

    #[Url(history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $status = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Business::class);
    }

    /**
     * Get the businesses the authenticated user may access.
     *
     * @return \Illuminate\Pagination\LengthAwarePaginator<int, Business>
     */
    #[Computed]
    public function businesses()
    {
        return Business::query()
            ->accessibleBy(auth()->user())
            ->withCount(['members', 'projects', 'boards', 'tasks'])
            ->when($this->search !== '', fn ($query) => $query->where('name', 'like', '%'.$this->search.'%'))
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->orderBy('name')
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
    <x-page-header :title="__('Businesses')" :description="__('The organisations and workspaces you have access to.')">
        <x-slot:actions>
            @can('create', Business::class)
                <flux:button :href="route('businesses.create')" variant="primary" icon="plus" wire:navigate>
                    {{ __('New Business') }}
                </flux:button>
            @endcan
            <x-help-link help-key="businesses" />
        </x-slot:actions>
    </x-page-header>

    <div class="tf-filter-bar">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            :placeholder="__('Search businesses...')"
            class="lg:max-w-sm"
            clearable
        />

        <flux:select wire:model.live="status" class="lg:w-48">
            <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
            @foreach (BusinessStatus::cases() as $businessStatus)
                <flux:select.option :value="$businessStatus->value">{{ $businessStatus->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        @if ($search !== '' || $status !== '')
            <flux:button wire:click="clearFilters" variant="ghost" size="sm" icon="x-mark">
                {{ __('Clear filters') }}
            </flux:button>
        @endif

        <span class="text-xs font-medium text-zinc-400 lg:ms-auto dark:text-zinc-500">
            {{ trans_choice(':count business|:count businesses', $this->businesses->total()) }}
        </span>
    </div>

    @if ($this->businesses->isEmpty())
        <div class="tf-panel p-5">
            <x-empty-state
                icon="building-office"
                :heading="__('No businesses found')"
                :description="$search !== '' || $status !== ''
                    ? __('Try adjusting your search or filters.')
                    : __('Create your first business to group projects and boards.')"
            >
                @can('create', Business::class)
                    <x-slot:action>
                        <flux:button :href="route('businesses.create')" variant="primary" size="sm" icon="plus" wire:navigate>
                            {{ __('Create Business') }}
                        </flux:button>
                    </x-slot:action>
                @endcan
            </x-empty-state>
        </div>
    @else
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($this->businesses as $business)
                <article wire:key="business-{{ $business->id }}" class="tf-panel flex flex-col">
                    <div class="tf-panel-body flex-1 space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <span class="tf-icon-tile-brand size-11">
                                <flux:icon name="building-office" variant="micro" class="size-5" />
                            </span>

                            <flux:badge :color="$business->status->color()" size="sm">{{ $business->status->label() }}</flux:badge>
                        </div>

                        <div>
                            <h3 class="truncate text-base font-semibold text-zinc-900 dark:text-white">{{ $business->name }}</h3>
                            <p class="mt-1 line-clamp-2 text-sm leading-6 text-zinc-500 dark:text-zinc-400">
                                {{ $business->description ?: __('No description') }}
                            </p>
                        </div>

                        <div class="grid grid-cols-3 gap-2 text-center">
                            <div class="rounded-xl bg-zinc-50 px-2 py-2 dark:bg-white/5">
                                <p class="text-lg font-semibold text-zinc-900 dark:text-white">{{ $business->projects_count }}</p>
                                <p class="text-[10px] font-semibold tracking-wide text-zinc-400 uppercase dark:text-zinc-500">{{ __('Projects') }}</p>
                            </div>
                            <div class="rounded-xl bg-zinc-50 px-2 py-2 dark:bg-white/5">
                                <p class="text-lg font-semibold text-zinc-900 dark:text-white">{{ $business->boards_count }}</p>
                                <p class="text-[10px] font-semibold tracking-wide text-zinc-400 uppercase dark:text-zinc-500">{{ __('Boards') }}</p>
                            </div>
                            <div class="rounded-xl bg-zinc-50 px-2 py-2 dark:bg-white/5">
                                <p class="text-lg font-semibold text-zinc-900 dark:text-white">{{ $business->members_count }}</p>
                                <p class="text-[10px] font-semibold tracking-wide text-zinc-400 uppercase dark:text-zinc-500">{{ __('Members') }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2 border-t border-zinc-100 px-5 py-3 dark:border-white/5">
                        @can('switch', $business)
                            <form method="POST" action="{{ route('businesses.switch', $business) }}">
                                @csrf
                                <flux:button type="submit" variant="primary" size="sm" icon="arrow-right-start-on-rectangle">
                                    {{ __('Switch') }}
                                </flux:button>
                            </form>
                        @endcan

                        @can('update', $business)
                            <flux:button :href="route('businesses.edit', $business)" variant="ghost" size="sm" icon="pencil" wire:navigate>
                                {{ __('Manage') }}
                            </flux:button>
                        @endcan
                    </div>
                </article>
            @endforeach
        </div>

        <div class="tf-panel-footer">
            {{ $this->businesses->links() }}
        </div>
    @endif
</div>
