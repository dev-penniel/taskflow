@props([
    'priority',
    'showLabel' => true,
])

@php
    $toneClasses = match ($priority->color()) {
        'green' => 'bg-emerald-50 text-emerald-700 ring-emerald-200/70 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20',
        'blue' => 'bg-blue-50 text-blue-700 ring-blue-200/70 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/20',
        'orange' => 'bg-orange-50 text-orange-700 ring-orange-200/70 dark:bg-orange-500/10 dark:text-orange-300 dark:ring-orange-500/20',
        default => 'bg-red-50 text-red-700 ring-red-200/70 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/20',
    };

    $dotClasses = match ($priority->color()) {
        'green' => 'bg-emerald-500',
        'blue' => 'bg-blue-500',
        'orange' => 'bg-orange-500',
        default => 'bg-red-500',
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold ring-1 ring-inset '.$toneClasses]) }} title="{{ __('Priority: :priority', ['priority' => $priority->label()]) }}">
    <span class="size-1.5 rounded-full {{ $dotClasses }}"></span>
    @if ($showLabel)
        {{ $priority->label() }}
    @endif
</span>
