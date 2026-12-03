<?php

use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Support\Audience;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Article Editor')] class extends Component
{
    public ?KnowledgeArticle $article = null;

    public string $title = '';

    public ?int $knowledge_category_id = null;

    public string $excerpt = '';

    public string $body = '';

    public string $help_key = '';

    public string $icon = 'document-text';

    /** @var array<string, array<int, string>> */
    public array $audiences = [];

    public bool $is_published = false;

    public bool $is_featured = false;

    public int $position = 0;

    /** @var array<int, int> */
    public array $related_article_ids = [];

    public bool $showPreview = false;

    public function mount(?KnowledgeArticle $article = null): void
    {
        Gate::authorize($article ? 'update' : 'create', $article ?? KnowledgeArticle::class);

        $this->article = $article;
        $this->audiences = Audience::normalize($article?->audiences);

        if ($article === null) {
            return;
        }

        $this->title = $article->title;
        $this->knowledge_category_id = $article->knowledge_category_id;
        $this->excerpt = $article->excerpt ?? '';
        $this->body = $article->body;
        $this->help_key = $article->help_key ?? '';
        $this->icon = $article->icon ?? 'document-text';
        $this->is_published = $article->is_published;
        $this->is_featured = $article->is_featured;
        $this->position = $article->position;
        $this->related_article_ids = $article->relatedArticles()->pluck('knowledge_articles.id')->all();
    }

    /**
     * Get the categories available to the article.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, KnowledgeCategory>
     */
    #[Computed]
    public function categories()
    {
        return KnowledgeCategory::query()->orderBy('position')->orderBy('name')->get();
    }

    /**
     * Get the articles that can be related to this one.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, KnowledgeArticle>
     */
    #[Computed]
    public function relatedOptions()
    {
        return KnowledgeArticle::query()
            ->when($this->article, fn ($query) => $query->whereKeyNot($this->article->getKey()))
            ->orderBy('title')
            ->get(['id', 'title']);
    }

    /**
     * Get the rendered preview of the article body.
     */
    #[Computed]
    public function previewHtml(): string
    {
        return Str::markdown($this->body, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }

    public function save(): void
    {
        Gate::authorize($this->article ? 'update' : 'create', $this->article ?? KnowledgeArticle::class);

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:180'],
            'knowledge_category_id' => ['nullable', 'integer', 'exists:knowledge_categories,id'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string'],
            'help_key' => [
                'nullable',
                'string',
                'max:100',
                'alpha_dash',
                Rule::unique('knowledge_articles', 'help_key')->ignore($this->article?->id),
            ],
            'icon' => ['nullable', 'string', 'max:100'],
            'audiences' => ['array'],
            'audiences.*' => ['array'],
            'audiences.*.*' => ['string'],
            'is_published' => ['boolean'],
            'is_featured' => ['boolean'],
            'position' => ['integer', 'min:0'],
            'related_article_ids' => ['array'],
            'related_article_ids.*' => ['integer', 'exists:knowledge_articles,id'],
        ]);

        $attributes = [
            'title' => $validated['title'],
            'knowledge_category_id' => $validated['knowledge_category_id'] ?? null,
            'excerpt' => $validated['excerpt'] ?: null,
            'body' => $validated['body'],
            'help_key' => $validated['help_key'] ?: null,
            'icon' => $validated['icon'] ?: null,
            'audiences' => Audience::normalize($validated['audiences'] ?? []),
            'is_published' => $validated['is_published'],
            'is_featured' => $validated['is_featured'],
            'position' => $validated['position'],
            'updated_by' => auth()->id(),
        ];

        if ($this->article === null) {
            $article = KnowledgeArticle::create([
                ...$attributes,
                'created_by' => auth()->id(),
            ]);
        } else {
            $article = $this->article;
            $article->update($attributes);
        }

        $article->syncRelatedArticles($validated['related_article_ids'] ?? []);

        Flux::toast(
            variant: 'success',
            text: $article->is_published ? __('Article saved and published.') : __('Article saved as a draft.'),
        );

        $this->redirectRoute('learning.articles.index', navigate: true);
    }

    public function delete(): void
    {
        if ($this->article === null) {
            return;
        }

        Gate::authorize('delete', $this->article);

        $this->article->delete();

        Flux::toast(variant: 'success', text: __('Article deleted.'));

        $this->redirectRoute('learning.articles.index', navigate: true);
    }
}; ?>

@php
    $optionGroups = Audience::optionGroups();
@endphp

<div class="space-y-6">
    <x-page-header
        :title="$article ? __('Edit article') : __('New article')"
        :description="__('Write clear, practical guidance. Markdown is supported, so headings, lists, links and callouts are easy to add.')"
    >
        <x-slot:actions>
            <flux:button :href="route('learning.articles.index')" variant="ghost" icon="arrow-left" wire:navigate>
                {{ __('Back to articles') }}
            </flux:button>

            @if ($article)
                <flux:button :href="route('help.show', $article)" variant="ghost" icon="eye" wire:navigate>
                    {{ __('Preview') }}
                </flux:button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <form wire:submit="save" class="tf-form-card">
        <div class="flex items-center gap-3">
            <span class="tf-icon-tile-brand">
                <flux:icon name="document-text" variant="micro" class="size-5" />
            </span>
            <div>
                <p class="tf-eyebrow">{{ __('Article content') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Use plain language and short steps. People can read this without any training.') }}</p>
            </div>
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:input wire:model="title" :label="__('Title')" type="text" required />

            <flux:select wire:model="knowledge_category_id" :label="__('Category')">
                <flux:select.option value="">{{ __('Uncategorised') }}</flux:select.option>
                @foreach ($this->categories as $articleCategory)
                    <flux:select.option :value="$articleCategory->id">{{ $articleCategory->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="sm:col-span-2">
                <flux:textarea wire:model="excerpt" :label="__('Short summary')" rows="2" :description="__('Shown on cards and search results. Keep it to one or two sentences.')" />
            </div>

            <div class="sm:col-span-2">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <flux:label>{{ __('Article body') }}</flux:label>
                    <flux:button wire:click="$toggle('showPreview')" type="button" variant="ghost" size="xs" :icon="$showPreview ? 'pencil-square' : 'eye'">
                        {{ $showPreview ? __('Edit markdown') : __('Preview') }}
                    </flux:button>
                </div>

                @if ($showPreview)
                    <div class="tf-prose min-h-48 rounded-xl border border-zinc-200 bg-zinc-50/60 p-4 dark:border-white/10 dark:bg-white/[0.03]">
                        @if (trim($body) === '')
                            <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Nothing to preview yet. Start writing in the markdown editor.') }}</p>
                        @else
                            {!! $this->previewHtml !!}
                        @endif
                    </div>
                @else
                    <flux:textarea wire:model.live.debounce.500ms="body" rows="16" :description="__('Markdown supported: # headings, **bold**, lists, links and images.')" />
                @endif
            </div>

            <flux:input wire:model="help_key" :label="__('Contextual help key')" type="text" :description="__('Optional. Used to link this guide from a Help button in the app, for example dashboard or tasks.')" />

            <flux:input wire:model="icon" :label="__('Icon name')" type="text" :description="__('A Heroicon name, such as book-open or clipboard-document-list.')" />
        </div>

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div class="space-y-4">
                <flux:switch wire:model="is_published" :label="__('Published')" :description="__('Only published guides appear in the Help Centre for readers.')" />
                <flux:switch wire:model="is_featured" :label="__('Recommended guide')" :description="__('Featured guides are highlighted on the Help Centre home page.')" />
            </div>

            <flux:input wire:model="position" :label="__('Display order')" type="number" min="0" :description="__('Lower numbers appear first.')" />
        </div>

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        <div>
            <p class="tf-eyebrow">{{ __('Who can see this guide?') }}</p>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Leave every box empty to show the guide to everyone. Selecting options limits it to people with at least one match.') }}</p>

            <div class="mt-4 grid gap-4 lg:grid-cols-2">
                @foreach ($optionGroups as $group)
                    <div class="rounded-xl border border-zinc-200/80 bg-zinc-50/60 p-4 dark:border-white/10 dark:bg-white/[0.03]">
                        <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $group['label'] }}</p>

                        <div class="mt-3 grid gap-2 sm:grid-cols-2">
                            @foreach ($group['options'] as $option)
                                <label class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300">
                                    <input
                                        type="checkbox"
                                        wire:model="audiences.{{ $group['key'] }}"
                                        value="{{ $option['value'] }}"
                                        class="size-4 rounded border-zinc-300 text-brand-600 focus:ring-brand-500 dark:border-white/20 dark:bg-white/10"
                                    >
                                    {{ $option['label'] }}
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        <div>
            <p class="tf-eyebrow">{{ __('Related guides') }}</p>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Pick a few guides that answer the next question a reader is likely to have.') }}</p>

            @if ($this->relatedOptions->isEmpty())
                <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">{{ __('There are no other articles yet.') }}</p>
            @else
                <div class="mt-3 grid max-h-56 gap-2 overflow-y-auto rounded-xl border border-zinc-200/80 bg-zinc-50/60 p-3 sm:grid-cols-2 dark:border-white/10 dark:bg-white/[0.03]">
                    @foreach ($this->relatedOptions as $relatedOption)
                        <label class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300">
                            <input
                                type="checkbox"
                                wire:model="related_article_ids"
                                value="{{ $relatedOption->id }}"
                                class="size-4 rounded border-zinc-300 text-brand-600 focus:ring-brand-500 dark:border-white/20 dark:bg-white/10"
                            >
                            {{ $relatedOption->title }}
                        </label>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="flex flex-col-reverse gap-2 border-t border-zinc-100 pt-5 sm:flex-row sm:items-center sm:justify-between dark:border-white/5">
            <div>
                @if ($article)
                    <flux:button wire:click="delete" wire:confirm="{{ __('Delete this article? This cannot be undone.') }}" type="button" variant="ghost" icon="trash" class="text-red-600! dark:text-red-400!">
                        {{ __('Delete article') }}
                    </flux:button>
                @endif
            </div>

            <div class="flex items-center justify-end gap-2">
                <flux:button :href="route('learning.articles.index')" variant="ghost" wire:navigate>
                    {{ __('Cancel') }}
                </flux:button>
                <flux:button type="submit" variant="primary" icon="check">
                    {{ $article ? __('Save changes') : __('Create article') }}
                </flux:button>
            </div>
        </div>
    </form>
</div>
