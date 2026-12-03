@props([
    'columns',
    'board',
    'canContribute' => false,
    'canCreateTasks' => false,
])

@php
    $tones = [
        'zinc' => ['bar' => 'bg-zinc-400', 'soft' => 'bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-300'],
        'blue' => ['bar' => 'bg-blue-400', 'soft' => 'bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-300'],
        'amber' => ['bar' => 'bg-amber-400', 'soft' => 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300'],
        'green' => ['bar' => 'bg-emerald-400', 'soft' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300'],
        'purple' => ['bar' => 'bg-purple-400', 'soft' => 'bg-purple-50 text-purple-700 dark:bg-purple-500/10 dark:text-purple-300'],
        'red' => ['bar' => 'bg-red-400', 'soft' => 'bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-300'],
    ];
@endphp

<div {{ $attributes->merge(['class' => 'grid gap-4 md:grid-cols-2 xl:grid-cols-4']) }} x-data="{ dragging: null }">
    @foreach ($columns as $column)
        @php($tone = $tones[$column->color] ?? $tones['zinc'])

        <section
            wire:key="board-column-{{ $column->id }}"
            class="flex min-h-[28rem] flex-col overflow-hidden rounded-3xl border border-zinc-200/80 bg-zinc-100/60 transition dark:border-white/10 dark:bg-white/[0.03]"
            aria-label="{{ $column->name }}"
            x-data="{ over: false }"
            @if ($canContribute)
                @dragover.prevent="over = true"
                @dragleave="over = false"
                @drop.prevent="
                    over = false;
                    const taskId = Number($event.dataTransfer.getData('text/plain'));
                    if (! Number.isNaN(taskId) && taskId > 0) {
                        $wire.moveTask(taskId, {{ $column->id }});
                    }
                "
            @endif
            :class="over ? 'border-brand-400 ring-2 ring-brand-300/60 dark:border-brand-500 dark:ring-brand-500/30' : ''"
        >
            <header class="relative border-b border-zinc-200/70 bg-white/70 px-4 py-3.5 backdrop-blur-sm dark:border-white/10 dark:bg-zinc-900/50">
                <div class="absolute inset-x-0 top-0 h-1 {{ $tone['bar'] }}"></div>

                <div class="flex items-center justify-between gap-2">
                    <div class="flex min-w-0 items-center gap-2">
                        <span class="size-2 rounded-full {{ $tone['bar'] }}"></span>
                        <h3 class="truncate text-sm font-semibold text-zinc-800 dark:text-zinc-100">{{ $column->name }}</h3>
                        <span class="flex min-w-6 items-center justify-center rounded-full px-2 py-0.5 text-xs font-semibold {{ $tone['soft'] }}">
                            {{ $column->tasks->count() }}
                        </span>
                    </div>

                    @if ($canCreateTasks)
                        <flux:button
                            variant="ghost"
                            size="xs"
                            icon="plus"
                            :tooltip="__('Add task to :column', ['column' => $column->name])"
                            wire:click="openTaskModal({{ $column->id }})"
                        />
                    @endif
                </div>
            </header>

            <div class="flex flex-1 flex-col gap-3 p-3">
                @forelse ($column->tasks as $task)
                    @php($canMove = auth()->user()->can('updateStatus', $task))

                    <article
                        wire:key="board-task-{{ $task->id }}"
                        draggable="{{ $canMove ? 'true' : 'false' }}"
                        @if ($canMove)
                            @dragstart="
                                dragging = {{ $task->id }};
                                $event.dataTransfer.effectAllowed = 'move';
                                $event.dataTransfer.setData('text/plain', '{{ $task->id }}');
                            "
                            @dragend="dragging = null"
                        @endif
                        :class="dragging === {{ $task->id }} ? 'opacity-50 ring-2 ring-brand-400' : ''"
                        class="group relative rounded-2xl border p-3.5 shadow-xs transition duration-200 {{ $canMove ? 'cursor-grab hover:-translate-y-0.5 hover:shadow-md active:cursor-grabbing' : '' }} {{ $task->priority->cardClasses() }}"
                    >
                        <span class="absolute inset-y-3 start-0 w-1 rounded-full {{ $task->priority->accentClass() }}" aria-hidden="true"></span>

                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <x-priority-badge :priority="$task->priority" />

                                    @if ($task->isOverdue())
                                        <flux:badge color="red" size="sm">{{ __('Overdue') }}</flux:badge>
                                    @endif
                                </div>

                                <button
                                    type="button"
                                    wire:click="openTask({{ $task->id }})"
                                    class="mt-2 block w-full text-start text-sm leading-5 font-semibold text-zinc-900 hover:text-brand-600 dark:text-white dark:hover:text-brand-300"
                                >
                                    {{ $task->title }}
                                </button>
                            </div>

                            @can('updateStatus', $task)
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button
                                        variant="ghost"
                                        size="sm"
                                        icon="ellipsis-horizontal"
                                        :tooltip="__('Move task')"
                                        class="shrink-0 opacity-60 transition group-hover:opacity-100"
                                    />

                                    <flux:menu>
                                        <flux:menu.heading>{{ __('Move to') }}</flux:menu.heading>

                                        @foreach ($columns as $moveColumn)
                                            @if ($moveColumn->id !== $column->id)
                                                <flux:menu.item
                                                    wire:click="moveTask({{ $task->id }}, {{ $moveColumn->id }})"
                                                    icon="arrow-right"
                                                    class="cursor-pointer"
                                                >
                                                    {{ $moveColumn->name }}
                                                </flux:menu.item>
                                            @endif
                                        @endforeach
                                    </flux:menu>
                                </flux:dropdown>
                            @endcan
                        </div>

                        @if ($task->description)
                            <p class="mt-2 line-clamp-2 text-xs leading-5 text-zinc-500 dark:text-zinc-400">
                                {{ $task->description }}
                            </p>
                        @endif

                        <div class="mt-3 flex flex-wrap items-center gap-2 text-[11px] text-zinc-400 dark:text-zinc-500">
                            @if ($task->due_date)
                                <span @class([
                                    'inline-flex items-center gap-1 whitespace-nowrap',
                                    'font-semibold text-red-600 dark:text-red-400' => $task->isOverdue(),
                                ])>
                                    <flux:icon name="calendar-days" variant="micro" class="size-3.5" />
                                    {{ $task->due_date->format('M j') }}
                                </span>
                            @endif

                            <span class="inline-flex items-center gap-1">
                                <flux:icon name="chat-bubble-left-ellipsis" variant="micro" class="size-3.5" />
                                {{ $task->comments_count ?? 0 }}
                            </span>

                            <span class="inline-flex items-center gap-1">
                                <flux:icon name="paper-clip" variant="micro" class="size-3.5" />
                                {{ $task->attachments_count ?? 0 }}
                            </span>
                        </div>

                        <div class="mt-3 flex items-center justify-between gap-2 border-t border-zinc-100 pt-3 dark:border-white/5">
                            <x-assignee-stack :users="$task->assignees" :max="3" />

                            @if ($task->status->isCompleted())
                                <flux:badge color="green" size="sm">{{ __('Done') }}</flux:badge>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="flex flex-1 flex-col items-center justify-center rounded-2xl border border-dashed border-zinc-300/80 px-4 py-10 text-center dark:border-white/10">
                        <span class="flex size-11 items-center justify-center rounded-2xl bg-white text-zinc-400 shadow-xs dark:bg-white/5 dark:text-zinc-500">
                            <flux:icon name="rectangle-stack" variant="outline" class="size-5" />
                        </span>
                        <p class="mt-3 text-sm font-semibold text-zinc-600 dark:text-zinc-300">{{ __('No tasks') }}</p>
                        <p class="mt-1 text-xs text-zinc-400 dark:text-zinc-500">{{ __('Drop a task here to move it.') }}</p>
                    </div>
                @endforelse
            </div>
        </section>
    @endforeach
</div>
