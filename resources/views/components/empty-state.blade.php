@props([
    'icon' => 'inbox',
    'heading',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center rounded-2xl border border-dashed border-zinc-300 bg-white/60 px-6 py-12 text-center dark:border-white/15 dark:bg-white/[0.02]']) }}>
    <span class="flex size-14 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-50 to-mint-50 text-brand-500 ring-1 ring-brand-100 dark:from-brand-500/10 dark:to-mint-500/10 dark:text-brand-300 dark:ring-brand-500/20">
        <flux:icon :name="$icon" variant="outline" class="size-6" />
    </span>

    <flux:heading size="sm" class="mt-4">{{ $heading }}</flux:heading>

    @if ($description)
        <flux:text class="mt-1 max-w-sm">{{ $description }}</flux:text>
    @endif

    @isset($action)
        <div class="mt-5">{{ $action }}</div>
    @endisset
</div>
