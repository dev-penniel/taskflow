@props([
    'title',
    'description' => null,
    'eyebrow' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between']) }}>
    <div class="min-w-0">
        <div class="flex items-center gap-2">
            <span class="h-1 w-10 rounded-full bg-gradient-to-r from-brand-500 via-brand-400 to-mint-400"></span>

            @if ($eyebrow)
                <span class="tf-eyebrow">{{ $eyebrow }}</span>
            @endif
        </div>

        <flux:heading size="xl" level="1" class="tf-page-title mt-2">{{ $title }}</flux:heading>

        @if ($description)
            <flux:text class="mt-1.5 max-w-2xl text-sm text-zinc-500 dark:text-zinc-400">{{ $description }}</flux:text>
        @endif
    </div>

    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
