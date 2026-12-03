<?php

use App\Models\KnowledgeCategory;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Knowledge Categories')] class extends Component
{
    public ?KnowledgeCategory $editing = null;

    public string $name = '';

    public string $description = '';

    public string $icon = 'book-open';

    public string $color = 'brand';

    public int $position = 0;

    public bool $is_active = true;

    public function mount(): void
    {
        Gate::authorize('create', KnowledgeCategory::class);
    }

    /**
     * Get every knowledge category.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, KnowledgeCategory>
     */
    #[Computed]
    public function categories()
    {
        return KnowledgeCategory::query()
            ->withCount([
                'articles',
                'articles as published_articles_count' => fn ($query) => $query->where('is_published', true),
            ])
            ->orderBy('position')
            ->orderBy('name')
            ->get();
    }

    /**
     * The colours available to a category.
     *
     * @return array<int, string>
     */
    public function colors(): array
    {
        return ['brand', 'mint', 'blue', 'amber', 'purple', 'red', 'zinc'];
    }

    public function edit(int $categoryId): void
    {
        $category = KnowledgeCategory::query()->findOrFail($categoryId);

        Gate::authorize('update', $category);

        $this->editing = $category;
        $this->name = $category->name;
        $this->description = $category->description ?? '';
        $this->icon = $category->icon ?? 'book-open';
        $this->color = $category->color;
        $this->position = $category->position;
        $this->is_active = $category->is_active;
    }

    public function resetForm(): void
    {
        $this->reset('editing', 'name', 'description', 'icon', 'color', 'position', 'is_active');
        $this->icon = 'book-open';
        $this->color = 'brand';
        $this->is_active = true;
        $this->resetValidation();
    }

    public function save(): void
    {
        Gate::authorize($this->editing ? 'update' : 'create', $this->editing ?? KnowledgeCategory::class);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'icon' => ['nullable', 'string', 'max:100'],
            'color' => ['required', Rule::in($this->colors())],
            'position' => ['integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        $attributes = [
            'name' => $validated['name'],
            'description' => $validated['description'] ?: null,
            'icon' => $validated['icon'] ?: null,
            'color' => $validated['color'],
            'position' => $validated['position'],
            'is_active' => $validated['is_active'],
        ];

        if ($this->editing === null) {
            KnowledgeCategory::create([
                ...$attributes,
                'slug' => KnowledgeCategory::uniqueSlug($validated['name']),
            ]);
        } else {
            $this->editing->update($attributes);
        }

        Flux::toast(variant: 'success', text: $this->editing ? __('Category updated.') : __('Category created.'));

        $this->resetForm();
    }

    public function delete(int $categoryId): void
    {
        $category = KnowledgeCategory::query()->findOrFail($categoryId);

        Gate::authorize('delete', $category);

        $category->delete();

        if ($this->editing?->is($category)) {
            $this->resetForm();
        }

        Flux::toast(variant: 'success', text: __('Category deleted. Its articles are now uncategorised.'));
    }
}; ?>

<div class="space-y-6">
    <x-page-header
        :title="__('Knowledge categories')"
        :description="__('Group guides into the topics people naturally look for. Categories drive the Help Centre navigation.')"
    >
        <x-slot:actions>
            <flux:button :href="route('learning.articles.index')" variant="ghost" icon="arrow-left" wire:navigate>
                {{ __('Back to articles') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
        <form wire:submit="save" class="tf-form-card self-start">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="tf-icon-tile-brand">
                        <flux:icon name="folder" variant="micro" class="size-5" />
                    </span>
                    <div>
                        <p class="tf-eyebrow">{{ $editing ? __('Edit category') : __('New category') }}</p>
                        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Keep names short and familiar.') }}</p>
                    </div>
                </div>

                @if ($editing)
                    <flux:button wire:click="resetForm" type="button" variant="ghost" size="sm" icon="x-mark">
                        <span class="sr-only">{{ __('Cancel editing') }}</span>
                    </flux:button>
                @endif
            </div>

            <flux:input wire:model="name" :label="__('Name')" type="text" required />

            <flux:textarea wire:model="description" :label="__('Description')" rows="3" :description="__('A short line shown under the category name.')" />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="icon" :label="__('Icon')" type="text" :description="__('Heroicon name')" />

                <flux:select wire:model="color" :label="__('Colour')">
                    @foreach ($this->colors() as $colorOption)
                        <flux:select.option :value="$colorOption">{{ ucfirst($colorOption) }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <flux:input wire:model="position" :label="__('Display order')" type="number" min="0" />

            <flux:switch wire:model="is_active" :label="__('Active')" :description="__('Inactive categories are hidden from the Help Centre.')" />

            <div class="flex items-center justify-end gap-2">
                <flux:button type="submit" variant="primary" icon="check">
                    {{ $editing ? __('Save category') : __('Create category') }}
                </flux:button>
            </div>
        </form>

        <section class="tf-panel">
            <div class="tf-panel-header">
                <div class="flex items-center gap-3">
                    <span class="tf-icon-tile-brand">
                        <flux:icon name="squares-2x2" variant="micro" class="size-5" />
                    </span>
                    <div>
                        <flux:heading size="sm" level="2">{{ __('All categories') }}</flux:heading>
                        <flux:text class="text-sm">{{ trans_choice(':count category|:count categories', $this->categories->count()) }}</flux:text>
                    </div>
                </div>
            </div>

            @if ($this->categories->isEmpty())
                <div class="p-5">
                    <x-empty-state
                        icon="folder"
                        :heading="__('No categories yet')"
                        :description="__('Create a category to give your guides a clear home.')"
                    />
                </div>
            @else
                <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                    @foreach ($this->categories as $category)
                        <li wire:key="category-{{ $category->id }}" class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="flex items-start gap-3">
                                <span class="tf-icon-tile size-10">
                                    <flux:icon :name="$category->icon ?: 'book-open'" variant="micro" class="size-5" />
                                </span>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $category->name }}</p>
                                        <flux:badge size="sm" :color="$category->is_active ? 'green' : 'zinc'">
                                            {{ $category->is_active ? __('Active') : __('Hidden') }}
                                        </flux:badge>
                                    </div>
                                    <p class="mt-0.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $category->description ?: __('No description') }}</p>
                                    <p class="mt-1 text-xs text-zinc-400 dark:text-zinc-500">
                                        {{ trans_choice(':count article|:count articles', $category->articles_count) }}
                                        &middot; {{ __(':count published', ['count' => $category->published_articles_count]) }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center gap-1 sm:shrink-0">
                                <flux:button wire:click="edit({{ $category->id }})" variant="ghost" size="sm" icon="pencil-square">
                                    <span class="sr-only">{{ __('Edit') }}</span>
                                </flux:button>
                                <flux:button
                                    wire:click="delete({{ $category->id }})"
                                    wire:confirm="{{ __('Delete this category? Its articles will become uncategorised.') }}"
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    class="text-red-600! dark:text-red-400!"
                                >
                                    <span class="sr-only">{{ __('Delete') }}</span>
                                </flux:button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</div>
