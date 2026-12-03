@props([
    'helpKey' => null,
    'article' => null,
    'label' => null,
    'variant' => 'ghost',
    'size' => 'sm',
])

@php
    $article = $article ?? ($helpKey !== null
        ? \App\Models\KnowledgeArticle::query()->published()->where('help_key', $helpKey)->first()
        : null);

    $isVisible = $article !== null
        && \App\Support\LearningSettings::knowledgeBaseEnabled()
        && $article->isVisibleTo(auth()->user());
@endphp

@if ($isVisible)
    <flux:button
        :href="route('help.show', $article)"
        :variant="$variant"
        :size="$size"
        icon="question-mark-circle"
        wire:navigate
        {{ $attributes }}
    >
        {{ $label ?? __('Help') }}
    </flux:button>
@endif
