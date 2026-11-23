@props([
    'sidebar' => false,
    'inverted' => false,
])

<a
    {{ $attributes->merge(['class' => 'group flex min-w-0 items-center gap-3 rounded-xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-500']) }}
>
    <span class="relative flex size-9 shrink-0 items-center justify-center rounded-[0.95rem] bg-gradient-to-br from-brand-500 via-brand-600 to-brand-800 text-white shadow-[0_10px_24px_-10px_rgba(87,49,203,0.9)] ring-1 ring-white/25 transition duration-200 group-hover:scale-[1.03]">
        <x-app-logo-icon class="size-5" />

        <span class="absolute -top-0.5 -right-0.5 size-2.5 rounded-full bg-mint-400 ring-2 ring-white dark:ring-zinc-950"></span>
    </span>

    <span class="grid min-w-0 leading-tight">
        <span @class([
            'truncate text-[15px] font-semibold tracking-tight',
            'text-zinc-900 dark:text-white' => ! $inverted,
            'text-white' => $inverted,
        ])>
            {{ config('app.name', 'TaskFlow') }}
        </span>
        <span @class([
            'truncate text-[9px] font-semibold tracking-[0.2em] uppercase',
            'text-zinc-400 dark:text-zinc-500' => ! $inverted,
            'text-white/50' => $inverted,
        ])>
            {{ __('Workspace') }}
        </span>
    </span>
</a>
