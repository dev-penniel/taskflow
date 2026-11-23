@props([
    'label',
    'value',
    'icon' => 'chart-bar',
    'tone' => 'brand',
])

@php
    $toneClasses = match ($tone) {
        'blue' => 'bg-blue-50 text-blue-600 ring-blue-100 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/20',
        'green' => 'bg-emerald-50 text-emerald-600 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20',
        'amber' => 'bg-amber-50 text-amber-600 ring-amber-100 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/20',
        'red' => 'bg-red-50 text-red-600 ring-red-100 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/20',
        'purple' => 'bg-purple-50 text-purple-600 ring-purple-100 dark:bg-purple-500/10 dark:text-purple-300 dark:ring-purple-500/20',
        'mint' => 'bg-mint-50 text-mint-600 ring-mint-100 dark:bg-mint-500/10 dark:text-mint-300 dark:ring-mint-500/20',
        default => 'bg-brand-50 text-brand-600 ring-brand-100 dark:bg-brand-500/10 dark:text-brand-300 dark:ring-brand-500/20',
    };

    $glowClasses = match ($tone) {
        'blue' => 'from-blue-400/20',
        'green' => 'from-emerald-400/20',
        'amber' => 'from-amber-400/20',
        'red' => 'from-red-400/20',
        'purple' => 'from-purple-400/20',
        'mint' => 'from-mint-400/25',
        default => 'from-brand-400/25',
    };
@endphp

<div {{ $attributes->merge(['class' => 'group relative overflow-hidden rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-sm transition duration-200 hover:border-brand-200 hover:shadow-md sm:p-5 dark:border-white/10 dark:bg-zinc-900/80 dark:hover:border-brand-500/30']) }}>
    <div class="pointer-events-none absolute -top-10 -right-10 size-24 rounded-full bg-gradient-to-br {{ $glowClasses }} to-transparent opacity-0 blur-2xl transition duration-300 group-hover:opacity-100"></div>

    <div class="relative flex items-start justify-between gap-2 sm:gap-3">
        <div class="min-w-0">
            <flux:text class="text-[10px] leading-tight font-semibold tracking-[0.12em] text-zinc-500 uppercase sm:text-[11px] dark:text-zinc-400">{{ $label }}</flux:text>
            <p class="mt-1.5 text-2xl font-semibold tracking-tight text-zinc-900 sm:mt-2 sm:text-3xl dark:text-white">{{ $value }}</p>
        </div>

        <span class="flex size-8 shrink-0 items-center justify-center rounded-xl ring-1 sm:size-10 {{ $toneClasses }}">
            <flux:icon :name="$icon" variant="micro" class="size-4 sm:size-5" />
        </span>
    </div>

    @isset($footer)
        <div class="relative mt-2.5 text-xs text-zinc-500 sm:mt-3 dark:text-zinc-400">{{ $footer }}</div>
    @endisset
</div>
