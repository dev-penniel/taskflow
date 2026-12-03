@props([
    'tasksByStatus',
    'showAssignee' => true,
])

<div {{ $attributes->merge(['class' => 'grid gap-4 md:grid-cols-2 xl:grid-cols-4']) }} x-data="{ dragging: null }">
    @foreach (\App\Enums\TaskStatus::cases() as $taskStatus)
        @php
            $columnTasks = $tasksByStatus[$taskStatus->value] ?? collect();
            $canDrop = $columnTasks->contains(fn ($task) => auth()->user()->can('updateStatus', $task));

            $columnTone = match ($taskStatus) {
                \App\Enums\TaskStatus::Pending => 'from-zinc-400/20',
                \App\Enums\TaskStatus::InProgress => 'from-blue-400/20',
                \App\Enums\TaskStatus::Completed => 'from-emerald-400/20',
                \App\Enums\TaskStatus::Blocked => 'from-red-400/20',
            };
        @endphp

        <section
            wire:key="kanban-column-{{ $taskStatus->value }}"
            class="flex min-h-[28rem] flex-col overflow-hidden rounded-3xl border border-zinc-200/80 bg-zinc-100/60 transition dark:border-white/10 dark:bg-white/[0.03]"
            aria-label="{{ __(':status tasks', ['status' => $taskStatus->label()]) }}"
            x-data="{ over: false }"
            @if ($canDrop)
                @dragover.prevent="over = true"
                @dragleave="over = false"
                @drop.prevent="
                    over = false;
                    const taskId = Number($event.dataTransfer.getData('text/plain'));
                    if (! Number.isNaN(taskId) && taskId > 0) {
                        $wire.moveTask(taskId, '{{ $taskStatus->value }}');
                    }
                "
            @endif
            :class="over ? 'border-brand-400 ring-2 ring-brand-300/60 dark:border-brand-500 dark:ring-brand-500/30' : ''"
        >
            <header class="relative border-b border-zinc-200/70 bg-white/70 px-4 py-3.5 backdrop-blur-sm dark:border-white/10 dark:bg-zinc-900/50">
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r {{ $columnTone }} to-transparent"></div>

                <div class="flex items-center justify-between gap-2">
                    <x-status-badge :status="$taskStatus" />

                    <span class="flex min-w-6 items-center justify-center rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-semibold text-zinc-500 dark:bg-white/10 dark:text-zinc-300">
                        {{ $columnTasks->count() }}
                    </span>
                </div>
            </header>

            <div class="flex flex-1 flex-col gap-3 p-3">
                @forelse ($columnTasks as $task)
                    @php($canMove = auth()->user()->can('updateStatus', $task))

                    <article
                        wire:key="kanban-task-{{ $task->id }}"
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
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <p class="flex items-center gap-1.5 truncate text-[10px] font-semibold tracking-[0.14em] text-zinc-400 uppercase dark:text-zinc-500">
                                        <span class="size-1.5 shrink-0 rounded-full bg-brand-400"></span>
                                        {{ $task->project->name }}
                                    </p>

                                    <x-priority-badge :priority="$task->priority" />
                                </div>

                                <a
                                    href="{{ route('tasks.show', $task) }}"
                                    wire:navigate
                                    class="mt-1.5 block text-sm leading-5 font-semibold text-zinc-900 hover:text-brand-600 dark:text-white dark:hover:text-brand-300"
                                >
                                    {{ $task->title }}
                                </a>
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

                                        @foreach (\App\Enums\TaskStatus::cases() as $moveStatus)
                                            @if ($moveStatus !== $task->status)
                                                <flux:menu.item
                                                    wire:click="moveTask({{ $task->id }}, '{{ $moveStatus->value }}')"
                                                    icon="arrow-right"
                                                    class="cursor-pointer"
                                                >
                                                    {{ $moveStatus->label() }}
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

                        <div class="mt-3 flex items-center justify-between gap-2 border-t border-zinc-100 pt-3 dark:border-white/5">
                            <div class="flex min-w-0 items-center gap-2">
                                @if ($task->due_date)
                                    <span @class([
                                        'inline-flex items-center gap-1 whitespace-nowrap text-xs',
                                        'font-semibold text-red-600 dark:text-red-400' => $task->isOverdue(),
                                        'text-zinc-500 dark:text-zinc-400' => ! $task->isOverdue(),
                                    ])>
                                        <flux:icon name="calendar-days" variant="micro" class="size-4" />
                                        {{ $task->due_date->format('M j, Y') }}
                                    </span>

                                    @if ($task->isOverdue())
                                        <flux:badge color="red" size="sm" class="shrink-0">{{ __('Overdue') }}</flux:badge>
                                    @endif
                                @else
                                    <span class="inline-flex items-center gap-1 whitespace-nowrap text-xs text-zinc-400 dark:text-zinc-500">
                                        <flux:icon name="calendar-days" variant="micro" class="size-4" />
                                        {{ __('No due date') }}
                                    </span>
                                @endif
                            </div>

                            @if ($showAssignee)
                                @if ($task->assignedUser)
                                    <flux:tooltip :content="$task->assignedUser->name">
                                        <flux:avatar :initials="$task->assignedUser->initials()" size="xs" class="ring-2 ring-white dark:ring-zinc-900" />
                                    </flux:tooltip>
                                @else
                                    <span class="shrink-0 text-xs text-zinc-400 dark:text-zinc-500">{{ __('Unassigned') }}</span>
                                @endif
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="flex flex-1 flex-col items-center justify-center rounded-2xl border border-dashed border-zinc-300/80 px-4 py-10 text-center dark:border-white/10">
                        <span class="flex size-11 items-center justify-center rounded-2xl bg-white text-zinc-400 shadow-xs dark:bg-white/5 dark:text-zinc-500">
                            <flux:icon name="rectangle-stack" variant="outline" class="size-5" />
                        </span>
                        <p class="mt-3 text-sm font-semibold text-zinc-600 dark:text-zinc-300">{{ __('No tasks') }}</p>
                        <p class="mt-1 text-xs text-zinc-400 dark:text-zinc-500">{{ __('Tasks added to this status will appear here.') }}</p>
                    </div>
                @endforelse
            </div>
        </section>
    @endforeach
</div>
