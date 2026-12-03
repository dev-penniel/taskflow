<?php

use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Models\Tutorial;
use App\Support\LearningSettings;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Help Centre')] class extends Component
{
    #[Url(history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $category = '';

    public function mount(): void
    {
        if (LearningSettings::knowledgeBaseEnabled()) {
            Gate::authorize('viewAny', KnowledgeArticle::class);
        }
    }

    /**
     * Get the categories shown in the help centre.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, KnowledgeCategory>
     */
    #[Computed]
    public function categories()
    {
        return KnowledgeCategory::query()
            ->active()
            ->withCount(['articles as published_articles_count' => fn ($query) => $query->where('is_published', true)])
            ->orderBy('position')
            ->orderBy('name')
            ->get();
    }

    /**
     * Get the articles matching the current filters.
     *
     * @return \Illuminate\Support\Collection<int, KnowledgeArticle>
     */
    #[Computed]
    public function articles()
    {
        if (! LearningSettings::knowledgeBaseEnabled() && ! auth()->user()->can('manage-learning')) {
            return collect();
        }

        return KnowledgeArticle::query()
            ->published()
            ->with(['category', 'author'])
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($query): void {
                    $query->where('title', 'like', '%'.$this->search.'%')
                        ->orWhere('excerpt', 'like', '%'.$this->search.'%')
                        ->orWhere('body', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->category !== '', fn ($query) => $query->whereHas('category', fn ($query) => $query->where('slug', $this->category)))
            ->orderByDesc('is_featured')
            ->orderBy('position')
            ->orderBy('title')
            ->get()
            ->filter(fn (KnowledgeArticle $article) => $article->isVisibleTo(auth()->user()))
            ->values();
    }

    /**
     * Get the featured guides.
     *
     * @return \Illuminate\Support\Collection<int, KnowledgeArticle>
     */
    #[Computed]
    public function featuredArticles()
    {
        if (! LearningSettings::knowledgeBaseEnabled() && ! auth()->user()->can('manage-learning')) {
            return collect();
        }

        return KnowledgeArticle::query()
            ->published()
            ->featured()
            ->with('category')
            ->orderBy('position')
            ->take(6)
            ->get()
            ->filter(fn (KnowledgeArticle $article) => $article->isVisibleTo(auth()->user()))
            ->values();
    }

    /**
     * Get the tutorials available to the current user.
     *
     * @return \Illuminate\Support\Collection<int, Tutorial>
     */
    #[Computed]
    public function tutorials()
    {
        if (! LearningSettings::tutorialsEnabled()) {
            return collect();
        }

        return Tutorial::query()
            ->active()
            ->orderBy('position')
            ->orderBy('title')
            ->get()
            ->filter(fn (Tutorial $tutorial) => $tutorial->isAvailableTo(auth()->user()))
            ->values();
    }

    /**
     * Get the number of tutorials completed by the current user.
     */
    public function completedTutorialCount(): int
    {
        return $this->tutorials
            ->filter(fn (Tutorial $tutorial) => $tutorial->isCompletedBy(auth()->user()))
            ->count();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'category');
    }
}; ?>

@php
    $user = auth()->user();
    $knowledgeBaseEnabled = LearningSettings::knowledgeBaseEnabled();
    $canManageLearning = $user->can('manage-learning');
    $tutorialsEnabled = LearningSettings::tutorialsEnabled();
    $wantsTutorials = $user->wantsTutorials();
@endphp

<div class="space-y-6">
    <x-page-header
        :title="__('Help Centre')"
        :description="__('Short, practical guides for every part of TaskFlow. Search for an answer or start a guided tour.')"
    >
        <x-slot:actions>
            @can('manage-learning')
                <flux:button :href="route('learning.articles.index')" variant="ghost" icon="book-open" wire:navigate>
                    {{ __('Manage content') }}
                </flux:button>
                <flux:button :href="route('learning.settings')" variant="ghost" icon="cog" wire:navigate>
                    {{ __('Learning settings') }}
                </flux:button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if (! $knowledgeBaseEnabled && ! $canManageLearning)
        <section class="tf-panel p-8">
            <x-empty-state
                icon="book-open"
                :heading="__('The Help Centre is taking a short break')"
                :description="__('Knowledge base articles are currently disabled. Please contact an administrator if you need help.')"
            />
        </section>
    @else
        <section class="tf-hero relative overflow-hidden rounded-3xl p-6 text-white shadow-lg sm:p-8">
            <div class="tf-hero-mesh pointer-events-none absolute inset-0"></div>
            <div class="pointer-events-none absolute -top-20 -right-16 size-64 rounded-full bg-mint-300/20 blur-3xl"></div>

            <div class="relative max-w-2xl">
                <span class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-semibold tracking-[0.14em] uppercase backdrop-blur-sm">
                    <flux:icon name="academic-cap" variant="micro" class="size-3.5 text-mint-200" />
                    {{ __('Knowledge base') }}
                </span>

                <h1 class="mt-4 text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('How can we help?') }}</h1>
                <p class="mt-2 text-sm leading-6 text-white/70">
                    {{ __('Search the guides, browse a category, or launch a role-specific walkthrough.') }}
                </p>

                <div class="mt-6 flex flex-col gap-2 sm:flex-row">
                    <flux:input
                        wire:model.live.debounce.300ms="search"
                        icon="magnifying-glass"
                        :placeholder="__('Search guides, tasks, roles, reports...')"
                        class="w-full border-white/20! bg-white/95! text-zinc-900! sm:max-w-xl"
                        clearable
                    />

                    <flux:button wire:click="clearFilters" variant="ghost" class="border border-white/20! text-white! hover:bg-white/10!">
                        {{ __('Reset') }}
                    </flux:button>
                </div>
            </div>
        </section>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($this->categories as $category)
                <a
                    href="{{ route('help.index', ['category' => $category->slug]) }}"
                    wire:navigate
                    @class([
                        'tf-panel group p-4 transition hover:-translate-y-0.5 hover:border-brand-200 dark:hover:border-brand-500/30',
                        'border-brand-300 ring-2 ring-brand-200/70 dark:border-brand-500/50 dark:ring-brand-500/20' => $category->slug === $this->category,
                    ])
                >
                    <div class="flex items-start justify-between gap-3">
                        <span class="tf-icon-tile-brand">
                            <flux:icon :name="$category->icon ?: 'book-open'" variant="micro" class="size-5" />
                        </span>
                        <span class="text-xs font-semibold text-zinc-400 dark:text-zinc-500">{{ $category->published_articles_count }}</span>
                    </div>

                    <p class="mt-3 text-sm font-semibold text-zinc-900 group-hover:text-brand-700 dark:text-white dark:group-hover:text-brand-300">{{ $category->name }}</p>
                    <p class="mt-1 line-clamp-2 text-xs leading-5 text-zinc-500 dark:text-zinc-400">{{ $category->description }}</p>
                </a>
            @endforeach
        </section>

        @if ($this->featuredArticles->isNotEmpty() && $search === '' && $category === '')
            <section class="tf-panel">
                <div class="tf-panel-header">
                    <div class="flex items-center gap-3">
                        <span class="tf-icon-tile-mint">
                            <flux:icon name="sparkles" variant="micro" class="size-5" />
                        </span>
                        <div>
                            <flux:heading size="sm" level="2">{{ __('Recommended guides') }}</flux:heading>
                            <flux:text class="text-sm">{{ __('The quickest way to get comfortable with TaskFlow.') }}</flux:text>
                        </div>
                    </div>
                </div>

                <div class="grid gap-3 p-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($this->featuredArticles as $article)
                        <a href="{{ route('help.show', $article) }}" wire:navigate class="group rounded-2xl border border-zinc-200/80 bg-zinc-50/60 p-4 transition hover:border-brand-200 hover:bg-white dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-brand-500/30 dark:hover:bg-white/[0.05]">
                            <p class="text-xs font-semibold text-brand-600 dark:text-brand-300">{{ $article->category?->name ?? __('Guide') }}</p>
                            <p class="mt-1.5 text-sm font-semibold text-zinc-900 group-hover:text-brand-700 dark:text-white dark:group-hover:text-brand-300">{{ $article->title }}</p>
                            <p class="mt-1 line-clamp-2 text-xs leading-5 text-zinc-500 dark:text-zinc-400">{{ $article->excerpt }}</p>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="tf-panel" id="help-articles">
            <div class="tf-panel-header">
                <div class="flex items-center gap-3">
                    <span class="tf-icon-tile-brand">
                        <flux:icon name="book-open" variant="micro" class="size-5" />
                    </span>
                    <div>
                        <flux:heading size="sm" level="2">{{ $search !== '' ? __('Search results') : __('All guides') }}</flux:heading>
                        <flux:text class="text-sm">
                            {{ trans_choice(':count guide|:count guides', $this->articles->count()) }}
                            @if ($category !== '')
                                {{ __('in :category', ['category' => $this->categories->firstWhere('slug', $category)?->name ?? $category]) }}
                            @endif
                        </flux:text>
                    </div>
                </div>

                @if ($search !== '' || $category !== '')
                    <flux:button wire:click="clearFilters" variant="ghost" size="sm" icon="x-mark">
                        {{ __('Clear filters') }}
                    </flux:button>
                @endif
            </div>

            @if ($this->articles->isEmpty())
                <div class="p-5">
                    <x-empty-state
                        icon="magnifying-glass"
                        :heading="__('No guides match your search')"
                        :description="__('Try a broader phrase, or clear the filters to browse every guide.')"
                    />
                </div>
            @else
                <div class="grid gap-3 p-5 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($this->articles as $article)
                        <a href="{{ route('help.show', $article) }}" wire:navigate class="group flex flex-col rounded-2xl border border-zinc-200/80 p-4 transition hover:-translate-y-0.5 hover:border-brand-200 hover:bg-brand-50/30 dark:border-white/10 dark:hover:border-brand-500/30 dark:hover:bg-white/[0.04]">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-brand-600 dark:text-brand-300">{{ $article->category?->name ?? __('Guide') }}</span>
                                @if ($article->is_featured)
                                    <flux:icon name="sparkles" variant="micro" class="size-4 text-mint-500" />
                                @endif
                            </div>
                            <p class="mt-2 text-sm font-semibold text-zinc-900 group-hover:text-brand-700 dark:text-white dark:group-hover:text-brand-300">{{ $article->title }}</p>
                            <p class="mt-1 line-clamp-3 flex-1 text-xs leading-5 text-zinc-500 dark:text-zinc-400">{{ $article->excerpt }}</p>
                            <span class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-brand-600 dark:text-brand-300">
                                {{ __('Read guide') }}
                                <flux:icon name="arrow-right" variant="micro" class="size-3.5" />
                            </span>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    @if ($tutorialsEnabled)
        <section class="tf-panel" id="help-tutorials">
            <div class="tf-panel-header">
                <div class="flex items-center gap-3">
                    <span class="tf-icon-tile-amber">
                        <flux:icon name="play-circle" variant="micro" class="size-5" />
                    </span>
                    <div>
                        <flux:heading size="sm" level="2">{{ __('Guided tours') }}</flux:heading>
                        <flux:text class="text-sm">{{ __('Step-by-step walkthroughs matched to your role and access.') }}</flux:text>
                    </div>
                </div>

                <flux:button :href="route('tutorials.edit')" variant="ghost" size="sm" icon="cog" wire:navigate>
                    {{ __('Tour settings') }}
                </flux:button>
            </div>

            @if (! $wantsTutorials)
                <div class="p-5">
                    <x-empty-state
                        icon="pause-circle"
                        :heading="__('Guided tours are turned off')"
                        :description="__('You can turn them back on in your tutorial settings. The written guides above stay available either way.')"
                    >
                        <x-slot:action>
                            <flux:button :href="route('tutorials.edit')" variant="primary" size="sm" icon="cog" wire:navigate>
                                {{ __('Open tour settings') }}
                            </flux:button>
                        </x-slot:action>
                    </x-empty-state>
                </div>
            @elseif ($this->tutorials->isEmpty())
                <div class="p-5">
                    <x-empty-state
                        icon="play-circle"
                        :heading="__('No tours for your role yet')"
                        :description="__('There are no guided tours assigned to your current role or permissions. The written guides above are always available.')"
                    />
                </div>
            @else
                <div class="grid gap-3 p-5 sm:grid-cols-2">
                    @foreach ($this->tutorials as $tutorial)
                        @php
                            $progress = $tutorial->progressFor($user);
                            $isCompleted = $progress?->completed_at !== null;
                            $isInProgress = $progress !== null && ! $isCompleted && $progress->dismissed_at === null;
                            $stepCount = $tutorial->visibleStepsFor($user)->count();
                        @endphp

                        <div class="flex flex-col rounded-2xl border border-zinc-200/80 bg-zinc-50/60 p-4 dark:border-white/10 dark:bg-white/[0.03]">
                            <div class="flex items-start justify-between gap-3">
                                <span class="tf-icon-tile-amber">
                                    <flux:icon :name="$tutorial->icon ?: 'play-circle'" variant="micro" class="size-5" />
                                </span>
                                <flux:badge size="sm" :color="$isCompleted ? 'green' : ($isInProgress ? 'blue' : 'zinc')">
                                    {{ $isCompleted ? __('Completed') : ($isInProgress ? __('In progress') : __('Not started')) }}
                                </flux:badge>
                            </div>

                            <p class="mt-3 text-sm font-semibold text-zinc-900 dark:text-white">{{ $tutorial->title }}</p>
                            <p class="mt-1 flex-1 text-xs leading-5 text-zinc-500 dark:text-zinc-400">{{ $tutorial->description }}</p>

                            <div class="mt-3 flex flex-wrap items-center gap-2 text-[11px] text-zinc-500 dark:text-zinc-400">
                                <span class="inline-flex items-center gap-1">
                                    <flux:icon name="list-bullet" variant="micro" class="size-3.5" />
                                    {{ trans_choice(':count step|:count steps', $stepCount) }}
                                </span>
                                @if ($tutorial->estimated_minutes)
                                    <span class="inline-flex items-center gap-1">
                                        <flux:icon name="clock" variant="micro" class="size-3.5" />
                                        {{ __(':count min', ['count' => $tutorial->estimated_minutes]) }}
                                    </span>
                                @endif
                            </div>

                            <div class="mt-4">
                                <flux:button :href="route('help.tutorials.start', $tutorial)" variant="primary" size="sm" icon="play" wire:navigate>
                                    {{ $isCompleted ? __('Restart tour') : ($isInProgress ? __('Continue tour') : __('Start tour')) }}
                                </flux:button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    @endif
</div>
