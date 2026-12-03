<?php

use App\Models\Tutorial;
use App\Models\TutorialProgress;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Guided Tutorials')] class extends Component
{
    public function mount(): void
    {
        Gate::authorize('create', Tutorial::class);
    }

    /**
     * Get the tutorials with progress counters.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Tutorial>
     */
    #[Computed]
    public function tutorials()
    {
        return Tutorial::query()
            ->withCount([
                'steps',
                'progress',
                'progress as completed_progress_count' => fn ($query) => $query->whereNotNull('completed_at'),
                'progress as dismissed_progress_count' => fn ($query) => $query->whereNotNull('dismissed_at'),
            ])
            ->orderBy('position')
            ->orderBy('title')
            ->get();
    }

    /**
     * Get the overall tutorial statistics.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        return [
            'tutorials' => Tutorial::count(),
            'active' => Tutorial::where('is_active', true)->count(),
            'starts' => TutorialProgress::count(),
            'completed' => TutorialProgress::whereNotNull('completed_at')->count(),
            'incomplete' => TutorialProgress::whereNull('completed_at')->whereNull('dismissed_at')->count(),
        ];
    }

    /**
     * Get learners who started but have not finished a tour.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, TutorialProgress>
     */
    #[Computed]
    public function incompleteProgress()
    {
        return TutorialProgress::query()
            ->incomplete()
            ->whereNull('dismissed_at')
            ->with(['user', 'tutorial'])
            ->latest('last_seen_at')
            ->take(12)
            ->get();
    }

    public function toggleActive(int $tutorialId): void
    {
        $tutorial = Tutorial::query()->findOrFail($tutorialId);

        Gate::authorize('update', $tutorial);

        $tutorial->update(['is_active' => ! $tutorial->is_active]);

        Flux::toast(
            variant: 'success',
            text: $tutorial->is_active ? __('Tutorial enabled.') : __('Tutorial disabled.'),
        );
    }

    public function toggleAutoIntroduce(int $tutorialId): void
    {
        $tutorial = Tutorial::query()->findOrFail($tutorialId);

        Gate::authorize('update', $tutorial);

        $tutorial->update(['auto_introduce' => ! $tutorial->auto_introduce]);

        Flux::toast(variant: 'success', text: __('First-time introduction updated.'));
    }

    public function resetProgress(int $tutorialId): void
    {
        $tutorial = Tutorial::query()->findOrFail($tutorialId);

        Gate::authorize('resetProgress', $tutorial);

        $tutorial->progress()->delete();

        Flux::toast(variant: 'success', text: __('Progress reset for :tutorial.', ['tutorial' => $tutorial->title]));
    }

    public function resetLearnerProgress(int $progressId): void
    {
        $progress = TutorialProgress::query()->findOrFail($progressId);

        Gate::authorize('resetProgress', $progress->tutorial);

        $progress->delete();

        Flux::toast(variant: 'success', text: __('Learner progress reset.'));
    }

    public function deleteTutorial(int $tutorialId): void
    {
        $tutorial = Tutorial::query()->findOrFail($tutorialId);

        Gate::authorize('delete', $tutorial);

        $tutorial->delete();

        Flux::toast(variant: 'success', text: __('Tutorial deleted.'));
    }
}; ?>

<div class="space-y-6">
    <x-page-header
        :title="__('Guided tutorials')"
        :description="__('Build short, role-aware walkthroughs that highlight the interface and teach people in context.')"
    >
        <x-slot:actions>
            <flux:button :href="route('help.index').'#help-tutorials'" variant="ghost" icon="play-circle" wire:navigate>
                {{ __('See learner view') }}
            </flux:button>
            <flux:button :href="route('learning.tutorials.create')" variant="primary" icon="plus" wire:navigate>
                {{ __('New tutorial') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        <x-stat-card :label="__('Tutorials')" :value="$this->stats['tutorials']" icon="play-circle" tone="brand" />
        <x-stat-card :label="__('Active')" :value="$this->stats['active']" icon="check-circle" tone="mint" />
        <x-stat-card :label="__('Starts')" :value="$this->stats['starts']" icon="users" tone="blue" />
        <x-stat-card :label="__('Completed')" :value="$this->stats['completed']" icon="trophy" tone="purple" />
        <x-stat-card :label="__('In progress')" :value="$this->stats['incomplete']" icon="clock" tone="amber" />
    </div>

    <section class="tf-panel">
        <div class="tf-panel-header">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile-amber">
                    <flux:icon name="play-circle" variant="micro" class="size-5" />
                </span>
                <div>
                    <flux:heading size="sm" level="2">{{ __('Tour library') }}</flux:heading>
                    <flux:text class="text-sm">{{ __('Preview a tour exactly as a learner would see it.') }}</flux:text>
                </div>
            </div>
        </div>

        @if ($this->tutorials->isEmpty())
            <div class="p-5">
                <x-empty-state
                    icon="play-circle"
                    :heading="__('No tutorials yet')"
                    :description="__('Create a short walkthrough for the first thing a new teammate needs to learn.')"
                >
                    <x-slot:action>
                        <flux:button :href="route('learning.tutorials.create')" variant="primary" size="sm" icon="plus" wire:navigate>
                            {{ __('Create a tutorial') }}
                        </flux:button>
                    </x-slot:action>
                </x-empty-state>
            </div>
        @else
            <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                @foreach ($this->tutorials as $tutorial)
                    @php
                        $completionRate = $tutorial->progress_count > 0
                            ? (int) round(($tutorial->completed_progress_count / $tutorial->progress_count) * 100)
                            : 0;
                    @endphp

                    <li wire:key="tutorial-{{ $tutorial->id }}" class="px-5 py-5">
                        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                            <div class="flex min-w-0 items-start gap-3">
                                <span class="tf-icon-tile-amber size-10">
                                    <flux:icon :name="$tutorial->icon ?: 'play-circle'" variant="micro" class="size-5" />
                                </span>

                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $tutorial->title }}</p>
                                        <flux:badge size="sm" :color="$tutorial->is_active ? 'green' : 'zinc'">
                                            {{ $tutorial->is_active ? __('Active') : __('Disabled') }}
                                        </flux:badge>
                                        @if ($tutorial->auto_introduce)
                                            <flux:badge size="sm" color="purple">{{ __('Auto intro') }}</flux:badge>
                                        @endif
                                    </div>

                                    <p class="mt-1 max-w-2xl text-sm text-zinc-500 dark:text-zinc-400">{{ $tutorial->description ?: __('No description') }}</p>

                                    <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                        <span class="inline-flex items-center gap-1">
                                            <flux:icon name="list-bullet" variant="micro" class="size-3.5" />
                                            {{ trans_choice(':count step|:count steps', $tutorial->steps_count) }}
                                        </span>
                                        <span class="inline-flex items-center gap-1">
                                            <flux:icon name="users" variant="micro" class="size-3.5" />
                                            {{ trans_choice(':count learner|:count learners', $tutorial->progress_count) }}
                                        </span>
                                        <span class="inline-flex items-center gap-1">
                                            <flux:icon name="trophy" variant="micro" class="size-3.5" />
                                            {{ __(':rate% complete', ['rate' => $completionRate]) }}
                                        </span>
                                        <span class="inline-flex items-center gap-1">
                                            <flux:icon name="user-group" variant="micro" class="size-3.5" />
                                            {{ $tutorial->audienceSummary() }}
                                        </span>
                                    </div>

                                    @if ($tutorial->progress_count > 0)
                                        <div class="mt-3 flex max-w-md items-center gap-3">
                                            <div class="tf-progress flex-1">
                                                <div style="width: {{ $completionRate }}%"></div>
                                            </div>
                                            <span class="shrink-0 text-xs font-semibold text-zinc-500 dark:text-zinc-400">{{ $completionRate }}%</span>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-1 lg:justify-end">
                                <flux:button :href="route('learning.tutorials.preview', $tutorial)" variant="ghost" size="sm" icon="eye" wire:navigate>
                                    {{ __('Preview') }}
                                </flux:button>

                                <flux:button :href="route('learning.tutorials.edit', $tutorial)" variant="ghost" size="sm" icon="pencil-square" wire:navigate>
                                    {{ __('Edit') }}
                                </flux:button>

                                <flux:button wire:click="toggleActive({{ $tutorial->id }})" variant="ghost" size="sm" :icon="$tutorial->is_active ? 'pause-circle' : 'play-circle'">
                                    {{ $tutorial->is_active ? __('Disable') : __('Enable') }}
                                </flux:button>

                                <flux:button wire:click="toggleAutoIntroduce({{ $tutorial->id }})" variant="ghost" size="sm" icon="sparkles">
                                    {{ $tutorial->auto_introduce ? __('No auto intro') : __('Auto intro') }}
                                </flux:button>

                                <flux:button
                                    wire:click="resetProgress({{ $tutorial->id }})"
                                    wire:confirm="{{ __('Reset every learner\'s progress for this tutorial?') }}"
                                    variant="ghost"
                                    size="sm"
                                    icon="arrow-path"
                                >
                                    {{ __('Reset') }}
                                </flux:button>

                                <flux:button
                                    wire:click="deleteTutorial({{ $tutorial->id }})"
                                    wire:confirm="{{ __('Delete this tutorial and all of its progress?') }}"
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    class="text-red-600! dark:text-red-400!"
                                >
                                    <span class="sr-only">{{ __('Delete') }}</span>
                                </flux:button>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="tf-panel">
        <div class="tf-panel-header">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile-brand">
                    <flux:icon name="user-group" variant="micro" class="size-5" />
                </span>
                <div>
                    <flux:heading size="sm" level="2">{{ __('Learners who need a nudge') }}</flux:heading>
                    <flux:text class="text-sm">{{ __('People who started a tour but have not finished it yet.') }}</flux:text>
                </div>
            </div>
        </div>

        @if ($this->incompleteProgress->isEmpty())
            <div class="p-5">
                <x-empty-state
                    icon="check-circle"
                    :heading="__('Everyone is up to date')"
                    :description="__('No one has an unfinished tour right now.')"
                />
            </div>
        @else
            <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                @foreach ($this->incompleteProgress as $progress)
                    <li wire:key="progress-{{ $progress->id }}" class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex items-center gap-3">
                            <flux:avatar :name="$progress->user->name" :initials="$progress->user->initials()" size="sm" />
                            <div>
                                <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $progress->user->name }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $progress->tutorial->title }}
                                    &middot; {{ __('step :current of :total', ['current' => $progress->current_step + 1, 'total' => $progress->tutorial->steps()->count()]) }}
                                    @if ($progress->last_seen_at)
                                        &middot; {{ $progress->last_seen_at->diffForHumans() }}
                                    @endif
                                </p>
                            </div>
                        </div>

                        <flux:button wire:click="resetLearnerProgress({{ $progress->id }})" variant="ghost" size="sm" icon="arrow-path">
                            {{ __('Reset progress') }}
                        </flux:button>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
