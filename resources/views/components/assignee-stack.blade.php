@props([
    'users',
    'max' => 3,
    'size' => 'xs',
    'empty' => null,
])

@php
    $users = collect($users);
    $overflow = max($users->count() - $max, 0);
@endphp

@if ($users->isEmpty())
    <span class="text-xs text-zinc-400 dark:text-zinc-500">{{ $empty ?? __('Unassigned') }}</span>
@else
    <div class="flex items-center -space-x-1.5">
        @foreach ($users->take($max) as $assignee)
            <flux:tooltip :content="$assignee->name">
                <flux:avatar
                    :initials="$assignee->initials()"
                    :size="$size"
                    class="ring-2 ring-white dark:ring-zinc-900"
                />
            </flux:tooltip>
        @endforeach

        @if ($overflow > 0)
            <span class="inline-flex size-6 items-center justify-center rounded-full bg-zinc-100 text-[10px] font-semibold text-zinc-600 ring-2 ring-white dark:bg-white/10 dark:text-zinc-300 dark:ring-zinc-900">
                +{{ $overflow }}
            </span>
        @endif
    </div>
@endif
