<?php

use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Models\Tutorial;
use App\Support\LearningSettings;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Help Article')] class extends Component
{
    public KnowledgeArticle $article;

    public function mount(KnowledgeArticle $article): void
    {
        Gate::authorize('view', $article);

        $this->article = $article;
        $this->article->recordView();
    }

    /**
     * Get the guides related to this article.
     *
     * @return \Illuminate\Support\Collection<int, KnowledgeArticle>
     */
    #[Computed]
    public function relatedArticles()
    {
        $related = $this->article->relatedArticles()
            ->published()
            ->with('category')
            ->orderBy('position')
            ->get()
            ->filter(fn (KnowledgeArticle $article) => $article->isVisibleTo(auth()->user()))
            ->values();

        if ($related->isNotEmpty()) {
            return $related;
        }

        return KnowledgeArticle::query()
            ->published()
            ->with('category')
            ->when(
                $this->article->knowledge_category_id,
                fn ($query, $categoryId) => $query->where('knowledge_category_id', $categoryId),
            )
            ->whereKeyNot($this->article->getKey())
            ->orderByDesc('is_featured')
            ->orderBy('position')
            ->take(3)
            ->get()
            ->filter(fn (KnowledgeArticle $article) => $article->isVisibleTo(auth()->user()))
            ->values();
    }

    /**
     * Get other categories the reader may want to browse.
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
            ->take(6)
            ->get();
    }

    /**
     * Get a tutorial that matches the current reader.
     *
     * @return \Illuminate\Support\Collection<int, Tutorial>
     */
    #[Computed]
    public function tutorials()
    {
        if (! LearningSettings::tutorialsEnabled() || ! auth()->user()->wantsTutorials()) {
            return collect();
        }

        return Tutorial::query()
            ->active()
            ->orderBy('position')
            ->take(6)
            ->get()
            ->filter(fn (Tutorial $tutorial) => $tutorial->isAvailableTo(auth()->user()))
            ->take(3)
            ->values();
    }

    /**
     * Get the previous and next guides in the same category.
     *
     * @return array{previous: KnowledgeArticle|null, next: KnowledgeArticle|null}
     */
    #[Computed]
    public function neighbours(): array
    {
        $siblings = KnowledgeArticle::query()
            ->published()
            ->when(
                $this->article->knowledge_category_id,
                fn ($query, $categoryId) => $query->where('knowledge_category_id', $categoryId),
            )
            ->orderBy('position')
            ->orderBy('title')
            ->get()
            ->filter(fn (KnowledgeArticle $article) => $article->isVisibleTo(auth()->user()))
            ->values();

        $index = $siblings->search(fn (KnowledgeArticle $article) => $article->is($this->article));

        return [
            'previous' => $index !== false && $index > 0 ? $siblings->get($index - 1) : null,
            'next' => $index !== false && $index < $siblings->count() - 1 ? $siblings->get($index + 1) : null,
        ];
    }
}; ?>

@php
    $user = auth()->user();
    $canManageLearning = $user->can('manage-learning');
    $category = $article->category;
    $neighbours = $this->neighbours;
@endphp

<div class="space-y-6">
    <x-page-header :title="$article->title" :eyebrow="$category?->name ?? __('Help Centre')">
        <x-slot:actions>
            <flux:button :href="route('help.index')" variant="ghost" icon="arrow-left" wire:navigate>
                {{ __('All guides') }}
            </flux:button>

            @if ($canManageLearning)
                <flux:button :href="route('learning.articles.edit', $article)" variant="ghost" icon="pencil-square" wire:navigate>
                    {{ __('Edit guide') }}
                </flux:button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (! $article->is_published)
        <div class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50/70 p-4 text-sm text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-200">
            <flux:icon name="eye" variant="micro" class="mt-0.5 size-4 shrink-0" />
            <p>{{ __('This guide is still a draft. Only people who manage learning content can see it.') }}</p>
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <article class="tf-panel">
            <div class="border-b border-zinc-200/70 px-5 py-5 dark:border-white/10 sm:px-7">
                <div class="flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                    @if ($category)
                        <a href="{{ route('help.index', ['category' => $category->slug]) }}" wire:navigate class="inline-flex items-center gap-1 font-semibold text-brand-600 hover:text-brand-700 dark:text-brand-300 dark:hover:text-brand-200">
                            <flux:icon :name="$category->icon ?: 'book-open'" variant="micro" class="size-3.5" />
                            {{ $category->name }}
                        </a>
                        <span class="text-zinc-300 dark:text-zinc-600">&middot;</span>
                    @endif

                    <span class="inline-flex items-center gap-1">
                        <flux:icon name="clock" variant="micro" class="size-3.5" />
                        {{ __(':count min read', ['count' => max(1, (int) ceil(str_word_count(strip_tags($article->body)) / 200))]) }}
                    </span>

                    @if ($article->is_featured)
                        <span class="text-zinc-300 dark:text-zinc-600">&middot;</span>
                        <span class="inline-flex items-center gap-1 font-semibold text-mint-600 dark:text-mint-300">
                            <flux:icon name="sparkles" variant="micro" class="size-3.5" />
                            {{ __('Recommended') }}
                        </span>
                    @endif
                </div>

                @if ($article->excerpt)
                    <p class="mt-3 max-w-3xl text-base leading-7 text-zinc-600 dark:text-zinc-300">{{ $article->excerpt }}</p>
                @endif
            </div>

            <div class="tf-prose px-5 py-6 sm:px-7">
                {!! $article->renderedBody() !!}
            </div>

            <div class="flex flex-col gap-3 border-t border-zinc-200/70 px-5 py-5 dark:border-white/10 sm:flex-row sm:items-center sm:justify-between sm:px-7">
                <div class="flex items-center gap-2">
                    @if ($neighbours['previous'])
                        <flux:button :href="route('help.show', $neighbours['previous'])" variant="ghost" size="sm" icon="arrow-left" wire:navigate>
                            {{ __('Previous') }}
                        </flux:button>
                    @endif

                    @if ($neighbours['next'])
                        <flux:button :href="route('help.show', $neighbours['next'])" variant="ghost" size="sm" icon-trailing="arrow-right" wire:navigate>
                            {{ __('Next guide') }}
                        </flux:button>
                    @endif
                </div>

                <flux:button :href="route('help.index')" variant="primary" size="sm" icon="book-open" wire:navigate>
                    {{ __('Browse the Help Centre') }}
                </flux:button>
            </div>
        </article>

        <aside class="space-y-4">
            @if ($this->relatedArticles->isNotEmpty())
                <section class="tf-panel">
                    <div class="tf-panel-header">
                        <div class="flex items-center gap-2">
                            <span class="tf-icon-tile-mint size-8">
                                <flux:icon name="link" variant="micro" class="size-4" />
                            </span>
                            <flux:heading size="sm" level="2">{{ __('Related guides') }}</flux:heading>
                        </div>
                    </div>

                    <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                        @foreach ($this->relatedArticles as $related)
                            <li>
                                <a href="{{ route('help.show', $related) }}" wire:navigate class="group flex items-start gap-3 px-5 py-3.5 transition hover:bg-brand-50/40 dark:hover:bg-white/[0.03]">
                                    <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600 ring-1 ring-brand-100 dark:bg-brand-500/10 dark:text-brand-300 dark:ring-brand-500/20">
                                        <flux:icon name="document-text" variant="micro" class="size-3.5" />
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block text-sm font-semibold text-zinc-900 group-hover:text-brand-700 dark:text-white dark:group-hover:text-brand-300">{{ $related->title }}</span>
                                        <span class="mt-0.5 block text-xs text-zinc-500 dark:text-zinc-400">{{ $related->category?->name ?? __('Guide') }}</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($this->tutorials->isNotEmpty())
                <section class="tf-panel">
                    <div class="tf-panel-header">
                        <div class="flex items-center gap-2">
                            <span class="tf-icon-tile-amber size-8">
                                <flux:icon name="play-circle" variant="micro" class="size-4" />
                            </span>
                            <flux:heading size="sm" level="2">{{ __('Try it hands-on') }}</flux:heading>
                        </div>
                    </div>

                    <div class="space-y-2 p-3">
                        @foreach ($this->tutorials as $tutorial)
                            <a href="{{ route('help.tutorials.start', $tutorial) }}" wire:navigate class="flex items-center justify-between gap-3 rounded-xl border border-zinc-200/80 px-3 py-2.5 text-sm transition hover:border-brand-200 hover:bg-brand-50/40 dark:border-white/10 dark:hover:border-brand-500/30 dark:hover:bg-white/[0.03]">
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-zinc-900 dark:text-white">{{ $tutorial->title }}</span>
                                    <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ trans_choice(':count step|:count steps', $tutorial->steps->count()) }}</span>
                                </span>
                                <flux:icon name="play" variant="micro" class="size-4 shrink-0 text-brand-500" />
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="tf-panel">
                <div class="tf-panel-header">
                    <div class="flex items-center gap-2">
                        <span class="tf-icon-tile-brand size-8">
                            <flux:icon name="squares-2x2" variant="micro" class="size-4" />
                        </span>
                        <flux:heading size="sm" level="2">{{ __('Browse topics') }}</flux:heading>
                    </div>
                </div>

                <div class="flex flex-wrap gap-2 p-4">
                    @foreach ($this->categories as $helpCategory)
                        <a href="{{ route('help.index', ['category' => $helpCategory->slug]) }}" wire:navigate class="inline-flex items-center gap-1.5 rounded-full border border-zinc-200 px-2.5 py-1 text-xs font-medium text-zinc-600 transition hover:border-brand-200 hover:text-brand-700 dark:border-white/10 dark:text-zinc-300 dark:hover:border-brand-500/30 dark:hover:text-brand-300">
                            <flux:icon :name="$helpCategory->icon ?: 'book-open'" variant="micro" class="size-3.5" />
                            {{ $helpCategory->name }}
                        </a>
                    @endforeach
                </div>
            </section>
        </aside>
    </div>
</div>
