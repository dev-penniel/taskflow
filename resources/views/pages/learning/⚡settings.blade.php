<?php

use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Models\Tutorial;
use App\Models\TutorialProgress;
use App\Support\LearningSettings;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Learning Settings')] class extends Component
{
    public bool $knowledgeBaseEnabled = true;

    public bool $tutorialsEnabled = true;

    public bool $autoIntroduceTutorials = true;

    public function mount(): void
    {
        Gate::authorize('manage-learning');

        $this->knowledgeBaseEnabled = LearningSettings::knowledgeBaseEnabled();
        $this->tutorialsEnabled = LearningSettings::tutorialsEnabled();
        $this->autoIntroduceTutorials = LearningSettings::autoIntroduceTutorials();
    }

    /**
     * Get learning content statistics.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        $completed = TutorialProgress::whereNotNull('completed_at')->count();
        $starts = TutorialProgress::count();

        return [
            'categories' => KnowledgeCategory::count(),
            'articles' => KnowledgeArticle::count(),
            'published' => KnowledgeArticle::where('is_published', true)->count(),
            'tutorials' => Tutorial::count(),
            'active_tutorials' => Tutorial::where('is_active', true)->count(),
            'starts' => $starts,
            'completed' => $completed,
            'completion_rate' => $starts > 0 ? (int) round(($completed / $starts) * 100) : 0,
        ];
    }

    /**
     * Get the learners with unfinished tutorials.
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
            ->take(8)
            ->get();
    }

    public function save(): void
    {
        Gate::authorize('manage-learning');

        $validated = $this->validate([
            'knowledgeBaseEnabled' => ['boolean'],
            'tutorialsEnabled' => ['boolean'],
            'autoIntroduceTutorials' => ['boolean'],
        ]);

        LearningSettings::update(
            $validated['knowledgeBaseEnabled'],
            $validated['tutorialsEnabled'],
            $validated['autoIntroduceTutorials'],
        );

        Flux::toast(variant: 'success', text: __('Learning settings saved.'));
    }

    public function resetAllProgress(): void
    {
        Gate::authorize('manage-learning');

        TutorialProgress::query()->delete();

        Flux::toast(variant: 'success', text: __('All tutorial progress has been reset.'));
    }
}; ?>

<div class="space-y-6">
    <x-page-header
        :title="__('Learning settings')"
        :description="__('Control the Help Centre and guided tutorials for the whole workspace, and keep an eye on onboarding.')"
    >
        <x-slot:actions>
            <flux:button :href="route('help.index')" variant="ghost" icon="book-open" wire:navigate>
                {{ __('Open Help Centre') }}
            </flux:button>
            <flux:button :href="route('learning.tutorials.index')" variant="ghost" icon="play-circle" wire:navigate>
                {{ __('Manage tutorials') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card :label="__('Categories')" :value="$this->stats['categories']" icon="folder" tone="brand" />
        <x-stat-card :label="__('Published guides')" :value="$this->stats['published']" icon="book-open" tone="mint">
            <x-slot:footer>{{ __(':count total', ['count' => $this->stats['articles']]) }}</x-slot:footer>
        </x-stat-card>
        <x-stat-card :label="__('Active tutorials')" :value="$this->stats['active_tutorials']" icon="play-circle" tone="amber">
            <x-slot:footer>{{ __(':count total', ['count' => $this->stats['tutorials']]) }}</x-slot:footer>
        </x-stat-card>
        <x-stat-card :label="__('Completion rate')" :value="$this->stats['completion_rate'].'%'" icon="trophy" tone="purple">
            <x-slot:footer>{{ __(':completed of :starts starts', ['completed' => $this->stats['completed'], 'starts' => $this->stats['starts']]) }}</x-slot:footer>
        </x-stat-card>
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <form wire:submit="save" class="tf-form-card self-start">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile-brand">
                    <flux:icon name="academic-cap" variant="micro" class="size-5" />
                </span>
                <div>
                    <p class="tf-eyebrow">{{ __('Workspace learning') }}</p>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('These switches apply to everyone. Individual people can still turn tutorials off for themselves.') }}</p>
                </div>
            </div>

            <div class="divide-y divide-zinc-100 dark:divide-white/5">
                <div class="flex items-start justify-between gap-4 py-4">
                    <div>
                        <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ __('Knowledge base') }}</p>
                        <p class="mt-0.5 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Show the Help Centre, searchable guides and contextual help links.') }}</p>
                    </div>

                    <flux:switch wire:model="knowledgeBaseEnabled" :label="__('Enabled')" />
                </div>

                <div class="flex items-start justify-between gap-4 py-4">
                    <div>
                        <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ __('Guided tutorials') }}</p>
                        <p class="mt-0.5 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Allow people to launch step-by-step tours. Written guides stay available separately.') }}</p>
                    </div>

                    <flux:switch wire:model="tutorialsEnabled" :label="__('Enabled')" />
                </div>

                <div class="flex items-start justify-between gap-4 py-4">
                    <div>
                        <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ __('First-time introductions') }}</p>
                        <p class="mt-0.5 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Let eligible tutorials offer themselves automatically on a person\'s first dashboard visit.') }}</p>
                    </div>

                    <flux:switch wire:model="autoIntroduceTutorials" :label="__('Enabled')" />
                </div>
            </div>

            <div class="flex items-center justify-end gap-2">
                <flux:button type="submit" variant="primary" icon="check">
                    {{ __('Save settings') }}
                </flux:button>
            </div>
        </form>

        <section class="tf-panel self-start">
            <div class="tf-panel-header">
                <div class="flex items-center gap-3">
                    <span class="tf-icon-tile-amber">
                        <flux:icon name="user-group" variant="micro" class="size-5" />
                    </span>
                    <div>
                        <flux:heading size="sm" level="2">{{ __('Onboarding health') }}</flux:heading>
                        <flux:text class="text-sm">{{ __('People who have not finished a tour they started.') }}</flux:text>
                    </div>
                </div>
            </div>

            @if ($this->incompleteProgress->isEmpty())
                <div class="p-5">
                    <x-empty-state
                        icon="check-circle"
                        :heading="__('Nothing is stuck')"
                        :description="__('Every started tour has been completed or dismissed.')"
                    />
                </div>
            @else
                <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                    @foreach ($this->incompleteProgress as $progress)
                        <li wire:key="settings-progress-{{ $progress->id }}" class="flex items-center justify-between gap-3 px-5 py-3.5">
                            <div class="flex min-w-0 items-center gap-3">
                                <flux:avatar :name="$progress->user->name" :initials="$progress->user->initials()" size="xs" />
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-zinc-900 dark:text-white">{{ $progress->user->name }}</p>
                                    <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $progress->tutorial->title }}</p>
                                </div>
                            </div>

                            <span class="shrink-0 text-xs text-zinc-400 dark:text-zinc-500">
                                {{ __('Step :step', ['step' => $progress->current_step + 1]) }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="border-t border-zinc-200/70 px-5 py-4 dark:border-white/10">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ __('Reset all progress') }}</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Useful when tutorials change significantly.') }}</p>
                    </div>

                    <flux:button
                        wire:click="resetAllProgress"
                        wire:confirm="{{ __('Reset tutorial progress for every user?') }}"
                        variant="ghost"
                        size="sm"
                        icon="arrow-path"
                        class="text-red-600! dark:text-red-400!"
                    >
                        {{ __('Reset everything') }}
                    </flux:button>
                </div>
            </div>
        </section>
    </div>
</div>
