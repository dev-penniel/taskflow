<?php

use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Knowledge Articles')] class extends Component
{
    use WithPagination;

    #[Url(history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $status = '';

    #[Url(history: true)]
    public string $category = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', KnowledgeArticle::class);
    }

    /**
     * Get the filtered articles.
     *
     * @return \Illuminate\Pagination\LengthAwarePaginator<int, KnowledgeArticle>
     */
    #[Computed]
    public function articles()
    {
        return KnowledgeArticle::query()
            ->with(['category', 'author'])
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($query): void {
                    $query->where('title', 'like', '%'.$this->search.'%')
                        ->orWhere('excerpt', 'like', '%'.$this->search.'%')
                        ->orWhere('body', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->status === 'published', fn ($query) => $query->where('is_published', true))
            ->when($this->status === 'draft', fn ($query) => $query->where('is_published', false))
            ->when($this->category !== '', fn ($query) => $query->whereHas('category', fn ($query) => $query->where('slug', $this->category)))
            ->orderByDesc('is_featured')
            ->orderBy('position')
            ->orderByDesc('updated_at')
            ->paginate(12);
    }

    /**
     * Get the categories used by the filters and form.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, KnowledgeCategory>
     */
    #[Computed]
    public function categories()
    {
        return KnowledgeCategory::query()->orderBy('position')->orderBy('name')->get();
    }

    /**
     * Get the article counters.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        return [
            'total' => KnowledgeArticle::count(),
            'published' => KnowledgeArticle::where('is_published', true)->count(),
            'drafts' => KnowledgeArticle::where('is_published', false)->count(),
            'views' => (int) KnowledgeArticle::sum('view_count'),
        ];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedCategory(): void
    {
        $this->resetPage();
    }

    public function togglePublished(int $articleId): void
    {
        $article = KnowledgeArticle::query()->findOrFail($articleId);

        Gate::authorize('publish', $article);

        $article->update(['is_published' => ! $article->is_published]);

        Flux::toast(
            variant: 'success',
            text: $article->is_published
                ? __('Article published.')
                : __('Article moved back to draft.'),
        );
    }

    public function toggleFeatured(int $articleId): void
    {
        $article = KnowledgeArticle::query()->findOrFail($articleId);

        Gate::authorize('update', $article);

        $article->update(['is_featured' => ! $article->is_featured]);

        Flux::toast(variant: 'success', text: __('Recommended guide updated.'));
    }

    public function deleteArticle(int $articleId): void
    {
        $article = KnowledgeArticle::query()->findOrFail($articleId);

        Gate::authorize('delete', $article);

        $article->delete();

        Flux::toast(variant: 'success', text: __('Article deleted.'));
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'category');
        $this->resetPage();
    }
}; ?>

<div class="space-y-6">
    <x-page-header
        :title="__('Knowledge articles')"
        :description="__('Write, review and publish the guides people see in the Help Centre.')"
    >
        <x-slot:actions>
            <flux:button :href="route('help.index')" variant="ghost" icon="book-open" wire:navigate>
                {{ __('Open Help Centre') }}
            </flux:button>
            <flux:button :href="route('learning.articles.create')" variant="primary" icon="plus" wire:navigate>
                {{ __('New article') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card :label="__('All articles')" :value="$this->stats['total']" icon="document-text" tone="brand" />
        <x-stat-card :label="__('Published')" :value="$this->stats['published']" icon="check-circle" tone="mint" />
        <x-stat-card :label="__('Drafts')" :value="$this->stats['drafts']" icon="pencil-square" tone="amber" />
        <x-stat-card :label="__('Total views')" :value="$this->stats['views']" icon="eye" tone="blue" />
    </div>

    <div class="tf-filter-bar">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            :placeholder="__('Search articles...')"
            clearable
            class="w-full lg:max-w-sm"
        />

        <flux:select wire:model.live="status" class="w-full lg:w-44">
            <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
            <flux:select.option value="published">{{ __('Published') }}</flux:select.option>
            <flux:select.option value="draft">{{ __('Draft') }}</flux:select.option>
        </flux:select>

        <flux:select wire:model.live="category" class="w-full lg:w-52">
            <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
            @foreach ($this->categories as $articleCategory)
                <flux:select.option :value="$articleCategory->slug">{{ $articleCategory->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:button :href="route('learning.categories.index')" variant="ghost" icon="folder" wire:navigate>
            {{ __('Categories') }}
        </flux:button>

        <flux:spacer />

        @if ($search !== '' || $status !== '' || $category !== '')
            <flux:button wire:click="clearFilters" variant="ghost" icon="x-mark">
                {{ __('Clear') }}
            </flux:button>
        @endif
    </div>

    <section class="tf-panel">
        <div class="tf-panel-header">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile-brand">
                    <flux:icon name="book-open" variant="micro" class="size-5" />
                </span>
                <div>
                    <flux:heading size="sm" level="2">{{ __('Library') }}</flux:heading>
                    <flux:text class="text-sm">{{ trans_choice(':count article|:count articles', $this->articles->total()) }}</flux:text>
                </div>
            </div>
        </div>

        @if ($this->articles->isEmpty())
            <div class="p-5">
                <x-empty-state
                    icon="document-text"
                    :heading="__('No articles found')"
                    :description="__('Adjust the filters or write the first guide for your team.')"
                >
                    <x-slot:action>
                        <flux:button :href="route('learning.articles.create')" variant="primary" size="sm" icon="plus" wire:navigate>
                            {{ __('Write an article') }}
                        </flux:button>
                    </x-slot:action>
                </x-empty-state>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="tf-table">
                    <thead>
                        <tr>
                            <th>{{ __('Article') }}</th>
                            <th>{{ __('Category') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Views') }}</th>
                            <th class="text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->articles as $article)
                            <tr wire:key="article-{{ $article->id }}">
                                <td class="max-w-md">
                                    <div class="flex items-start gap-3">
                                        <span class="tf-icon-tile size-9">
                                            <flux:icon :name="$article->icon ?: 'document-text'" variant="micro" class="size-4.5" />
                                        </span>
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-zinc-900 dark:text-white">{{ $article->title }}</p>
                                            <p class="mt-0.5 line-clamp-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $article->excerpt ?: __('No summary yet') }}</p>
                                            <p class="mt-1 text-[11px] text-zinc-400 dark:text-zinc-500">
                                                {{ __('Updated :time', ['time' => $article->updated_at->diffForHumans()]) }}
                                                @if ($article->author)
                                                    &middot; {{ $article->author->name }}
                                                @endif
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="text-sm text-zinc-600 dark:text-zinc-300">{{ $article->category?->name ?? __('Uncategorised') }}</span>
                                </td>
                                <td>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <flux:badge size="sm" :color="$article->is_published ? 'green' : 'amber'">
                                            {{ $article->is_published ? __('Published') : __('Draft') }}
                                        </flux:badge>
                                        @if ($article->is_featured)
                                            <flux:badge size="sm" color="purple">{{ __('Recommended') }}</flux:badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-sm text-zinc-600 dark:text-zinc-300">{{ number_format($article->view_count) }}</td>
                                <td>
                                    <div class="flex flex-wrap items-center justify-end gap-1">
                                        <flux:button :href="route('help.show', $article)" variant="ghost" size="sm" icon="eye" wire:navigate>
                                            <span class="sr-only">{{ __('Preview') }}</span>
                                        </flux:button>

                                        <flux:button :href="route('learning.articles.edit', $article)" variant="ghost" size="sm" icon="pencil-square" wire:navigate>
                                            <span class="sr-only">{{ __('Edit') }}</span>
                                        </flux:button>

                                        <flux:button wire:click="togglePublished({{ $article->id }})" variant="ghost" size="sm" :icon="$article->is_published ? 'eye-slash' : 'check-circle'">
                                            <span class="sr-only">{{ $article->is_published ? __('Unpublish') : __('Publish') }}</span>
                                        </flux:button>

                                        <flux:button wire:click="toggleFeatured({{ $article->id }})" variant="ghost" size="sm" :icon="$article->is_featured ? 'star' : 'sparkles'">
                                            <span class="sr-only">{{ __('Toggle recommended') }}</span>
                                        </flux:button>

                                        <flux:button
                                            wire:click="deleteArticle({{ $article->id }})"
                                            wire:confirm="{{ __('Delete this article? This cannot be undone.') }}"
                                            variant="ghost"
                                            size="sm"
                                            icon="trash"
                                            class="text-red-600! dark:text-red-400!"
                                        >
                                            <span class="sr-only">{{ __('Delete') }}</span>
                                        </flux:button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-zinc-200/70 px-5 py-4 dark:border-white/10">
                {{ $this->articles->links() }}
            </div>
        @endif
    </section>
</div>
