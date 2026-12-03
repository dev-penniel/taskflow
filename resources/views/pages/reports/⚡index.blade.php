<?php

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Support\BusinessContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Reports')] class extends Component
{
    #[Url(history: true)]
    public string $from = '';

    #[Url(history: true)]
    public string $to = '';

    public function mount(): void
    {
        Gate::authorize('view-reports');
    }

    public function updatedFrom(): void
    {
        $this->validateOnly('from', ['from' => ['nullable', 'date']]);
    }

    public function updatedTo(): void
    {
        $this->validateOnly('to', [
            'to' => $this->from !== ''
                ? ['nullable', 'date', 'after_or_equal:from']
                : ['nullable', 'date'],
        ]);
    }

    public function clearFilters(): void
    {
        $this->reset('from', 'to');
    }

    /**
     * Build the base task query with the active date filters applied.
     *
     * @return Builder<Task>
     */
    private function baseTaskQuery(): Builder
    {
        return Task::query()
            ->visibleTo(auth()->user())
            ->when(app(BusinessContext::class)->id(), fn (Builder $query, $businessId) => $query->where('tasks.business_id', $businessId))
            ->when($this->from !== '', fn (Builder $query) => $query->whereDate('tasks.created_at', '>=', $this->from))
            ->when($this->to !== '', fn (Builder $query) => $query->whereDate('tasks.created_at', '<=', $this->to));
    }

    /**
     * Get the summary totals for the selected date range.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function summary(): array
    {
        $base = $this->baseTaskQuery();

        $total = (clone $base)->count();
        $completed = (clone $base)->where('status', TaskStatus::Completed)->count();

        return [
            'total' => $total,
            'completed' => $completed,
            'overdue' => (clone $base)->overdue()->count(),
            'completion_rate' => $total > 0 ? (int) round(($completed / $total) * 100) : 0,
        ];
    }

    /**
     * Get task totals grouped by status.
     *
     * @return array<int, array{status: TaskStatus, count: int, percentage: int}>
     */
    #[Computed]
    public function tasksByStatus(): array
    {
        $counts = $this->baseTaskQuery()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $total = $counts->sum();

        return collect(TaskStatus::cases())
            ->map(fn (TaskStatus $status) => [
                'status' => $status,
                'count' => (int) ($counts[$status->value] ?? 0),
                'percentage' => $total > 0 ? (int) round((($counts[$status->value] ?? 0) / $total) * 100) : 0,
            ])
            ->all();
    }

    /**
     * Get task totals grouped by project.
     *
     * @return \Illuminate\Support\Collection<int, Task>
     */
    #[Computed]
    public function tasksByProject()
    {
        return $this->baseTaskQuery()
            ->select(
                'project_id',
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count"),
            )
            ->groupBy('project_id')
            ->with('project')
            ->orderByDesc('total')
            ->get();
    }

    /**
     * Get task totals grouped by assigned user.
     *
     * @return \Illuminate\Support\Collection<int, Task>
     */
    #[Computed]
    public function tasksByUser()
    {
        return $this->baseTaskQuery()
            ->select(
                'assigned_user_id',
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count"),
                DB::raw("SUM(CASE WHEN status != 'completed' AND due_date IS NOT NULL AND due_date < CURRENT_DATE THEN 1 ELSE 0 END) as overdue_count"),
            )
            ->groupBy('assigned_user_id')
            ->with('assignedUser')
            ->orderByDesc('total')
            ->get();
    }

    /**
     * Get overdue tasks for the selected date range.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Task>
     */
    #[Computed]
    public function overdueTasks()
    {
        return $this->baseTaskQuery()
            ->overdue()
            ->with(['project', 'assignedUser'])
            ->orderBy('due_date')
            ->limit(50)
            ->get();
    }

    /**
     * Get completed tasks for the selected date range.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Task>
     */
    #[Computed]
    public function completedTasks()
    {
        return $this->baseTaskQuery()
            ->where('status', TaskStatus::Completed)
            ->with(['project', 'assignedUser'])
            ->orderByDesc('completed_at')
            ->limit(50)
            ->get();
    }
}; ?>

<div class="space-y-6">
    <x-page-header
        :title="__('Reports')"
        :description="__('Understand task progress across projects, teammates and deadlines.')"
    >
        <x-slot:actions>
            <x-help-link help-key="reports" />
        </x-slot:actions>
    </x-page-header>

    <div class="tf-surface p-5">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end">
            <flux:input wire:model.live="from" :label="__('Created From')" type="date" class="sm:max-w-xs" />
            <flux:input wire:model.live="to" :label="__('Created To')" type="date" class="sm:max-w-xs" />

            @if ($from !== '' || $to !== '')
                <flux:button wire:click="clearFilters" variant="ghost" size="sm">
                    {{ __('Clear dates') }}
                </flux:button>
            @endif
        </div>

        <flux:text class="mt-3 text-sm">
            {{ __('The date range filters tasks by when they were created. Leave both fields blank to include all tasks.') }}
        </flux:text>
    </div>

    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-stat-card :label="__('Total Tasks')" :value="$this->summary['total']" icon="clipboard-document-list" />
        <x-stat-card :label="__('Completed Tasks')" :value="$this->summary['completed']" icon="check-circle" tone="mint" />
        <x-stat-card :label="__('Overdue Tasks')" :value="$this->summary['overdue']" icon="exclamation-triangle" tone="red" />
        <x-stat-card :label="__('Completion Rate')" :value="$this->summary['completion_rate'].'%'" icon="chart-bar" tone="blue" />
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <section class="tf-panel">
            <div class="tf-panel-header">
                <flux:heading size="lg" level="2">{{ __('Tasks by Status') }}</flux:heading>
            </div>

            <table class="tf-table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Status') }}</th>
                        <th scope="col" class="text-end">{{ __('Tasks') }}</th>
                        <th scope="col" class="text-end">{{ __('Share') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->tasksByStatus as $row)
                        <tr wire:key="status-report-{{ $row['status']->value }}">
                            <td><x-status-badge :status="$row['status']" /></td>
                            <td class="text-end font-semibold text-zinc-900 dark:text-white">{{ $row['count'] }}</td>
                            <td class="text-end text-zinc-600 dark:text-zinc-300">{{ $row['percentage'] }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="tf-panel">
            <div class="tf-panel-header">
                <flux:heading size="lg" level="2">{{ __('Tasks by Project') }}</flux:heading>
            </div>

            @if ($this->tasksByProject->isEmpty())
                <div class="p-5">
                    <x-empty-state icon="folder" :heading="__('No project data')" :description="__('No tasks match the selected filters.')" />
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="tf-table min-w-[420px]">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Project') }}</th>
                                <th scope="col" class="text-end">{{ __('Tasks') }}</th>
                                <th scope="col" class="text-end">{{ __('Completed') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->tasksByProject as $row)
                                <tr wire:key="project-report-{{ $row->project_id }}">
                                    <td class="font-semibold text-zinc-900 dark:text-white">{{ $row->project?->name ?? __('Unknown project') }}</td>
                                    <td class="text-end text-zinc-600 dark:text-zinc-300">{{ $row->total }}</td>
                                    <td class="text-end text-zinc-600 dark:text-zinc-300">{{ $row->completed_count }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    <section class="tf-panel">
        <div class="tf-panel-header">
            <flux:heading size="lg" level="2">{{ __('Tasks by Assigned User') }}</flux:heading>
        </div>

        @if ($this->tasksByUser->isEmpty())
            <div class="p-5">
                <x-empty-state icon="users" :heading="__('No assignment data')" :description="__('No tasks match the selected filters.')" />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="tf-table min-w-[560px]">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('User') }}</th>
                            <th scope="col" class="text-end">{{ __('Tasks') }}</th>
                            <th scope="col" class="text-end">{{ __('Completed') }}</th>
                            <th scope="col" class="text-end">{{ __('Overdue') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->tasksByUser as $row)
                            <tr wire:key="user-report-{{ $row->assigned_user_id ?? 'unassigned' }}">
                                <td class="font-semibold text-zinc-900 dark:text-white">{{ $row->assignedUser?->name ?? __('Unassigned') }}</td>
                                <td class="text-end text-zinc-600 dark:text-zinc-300">{{ $row->total }}</td>
                                <td class="text-end text-zinc-600 dark:text-zinc-300">{{ $row->completed_count }}</td>
                                <td class="text-end {{ $row->overdue_count > 0 ? 'font-semibold text-red-600 dark:text-red-400' : 'text-zinc-600 dark:text-zinc-300' }}">
                                    {{ $row->overdue_count }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <div class="grid gap-6 xl:grid-cols-2">
        <section class="tf-panel">
            <div class="tf-panel-header">
                <flux:heading size="lg" level="2">{{ __('Overdue Tasks') }}</flux:heading>
                <flux:text class="mt-1 text-sm">{{ __('Showing up to 50 tasks ordered by due date.') }}</flux:text>
            </div>

            @if ($this->overdueTasks->isEmpty())
                <div class="p-5">
                    <x-empty-state icon="check-circle" :heading="__('No overdue tasks')" :description="__('Nothing is overdue for the selected filters.')" />
                </div>
            @else
                <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                    @foreach ($this->overdueTasks as $task)
                        <li wire:key="overdue-report-{{ $task->id }}" class="flex items-center justify-between gap-3 px-5 py-4">
                            <div class="min-w-0">
                                <a href="{{ route('tasks.show', $task) }}" wire:navigate class="block truncate font-medium text-zinc-900 hover:underline dark:text-white">
                                    {{ $task->title }}
                                </a>
                                <flux:text class="mt-1 text-sm">
                                    {{ $task->project->name }} &middot; {{ $task->assignedUser?->name ?? __('Unassigned') }}
                                </flux:text>
                            </div>
                            <flux:badge color="red" size="sm">{{ $task->due_date?->format('M j, Y') }}</flux:badge>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="tf-panel">
            <div class="tf-panel-header">
                <flux:heading size="lg" level="2">{{ __('Completed Tasks') }}</flux:heading>
                <flux:text class="mt-1 text-sm">{{ __('Showing up to 50 recently completed tasks.') }}</flux:text>
            </div>

            @if ($this->completedTasks->isEmpty())
                <div class="p-5">
                    <x-empty-state icon="clipboard-document-check" :heading="__('No completed tasks')" :description="__('No tasks have been completed for the selected filters.')" />
                </div>
            @else
                <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                    @foreach ($this->completedTasks as $task)
                        <li wire:key="completed-report-{{ $task->id }}" class="flex items-center justify-between gap-3 px-5 py-4">
                            <div class="min-w-0">
                                <a href="{{ route('tasks.show', $task) }}" wire:navigate class="block truncate font-medium text-zinc-900 hover:underline dark:text-white">
                                    {{ $task->title }}
                                </a>
                                <flux:text class="mt-1 text-sm">
                                    {{ $task->project->name }} &middot; {{ $task->assignedUser?->name ?? __('Unassigned') }}
                                </flux:text>
                            </div>
                            <flux:badge color="green" size="sm">{{ $task->completed_at?->format('M j, Y') }}</flux:badge>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</div>
