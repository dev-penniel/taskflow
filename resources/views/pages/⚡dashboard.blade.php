<?php

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\Tutorial;
use App\Models\User;
use App\Support\BusinessContext;
use App\Support\LearningSettings;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component
{
    /**
     * Statistics for administrators.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function adminStats(): array
    {
        $businessId = app(BusinessContext::class)->id();

        $projects = Project::query()
            ->when($businessId, fn ($query) => $query->where('business_id', $businessId));

        $tasks = Task::query()
            ->when($businessId, fn ($query) => $query->where('business_id', $businessId));

        return [
            'users' => User::count(),
            'active_users' => User::where('is_active', true)->count(),
            'projects' => (clone $projects)->count(),
            'active_projects' => (clone $projects)->where('status', ProjectStatus::Active)->count(),
            'tasks' => (clone $tasks)->count(),
            'pending' => (clone $tasks)->where('status', TaskStatus::Pending)->count(),
            'in_progress' => (clone $tasks)->where('status', TaskStatus::InProgress)->count(),
            'completed' => (clone $tasks)->where('status', TaskStatus::Completed)->count(),
            'blocked' => (clone $tasks)->where('status', TaskStatus::Blocked)->count(),
            'overdue' => (clone $tasks)->overdue()->count(),
            'open' => (clone $tasks)->where('status', '!=', TaskStatus::Completed)->count(),
        ];
    }

    /**
     * Statistics for the authenticated user's assigned tasks.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function myStats(): array
    {
        $tasks = Task::query()
            ->assignedTo(Auth::user())
            ->when(app(BusinessContext::class)->id(), fn ($query, $businessId) => $query->where('business_id', $businessId));

        return [
            'total' => (clone $tasks)->count(),
            'pending' => (clone $tasks)->where('status', TaskStatus::Pending)->count(),
            'in_progress' => (clone $tasks)->where('status', TaskStatus::InProgress)->count(),
            'completed' => (clone $tasks)->where('status', TaskStatus::Completed)->count(),
            'blocked' => (clone $tasks)->where('status', TaskStatus::Blocked)->count(),
            'overdue' => (clone $tasks)->overdue()->count(),
        ];
    }

    /**
     * Get the most recently created projects.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Project>
     */
    #[Computed]
    public function recentProjects()
    {
        return Project::query()
            ->with('owner')
            ->withCount([
                'tasks',
                'tasks as completed_tasks_count' => fn ($query) => $query->where('status', TaskStatus::Completed->value),
            ])
            ->when(app(BusinessContext::class)->id(), fn ($query, $businessId) => $query->where('business_id', $businessId))
            ->latest()
            ->take(5)
            ->get();
    }

    /**
     * Get the most recently created tasks.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Task>
     */
    #[Computed]
    public function recentTasks()
    {
        return Task::query()
            ->with(['project', 'assignedUser'])
            ->when(app(BusinessContext::class)->id(), fn ($query, $businessId) => $query->where('business_id', $businessId))
            ->latest()
            ->take(6)
            ->get();
    }

    /**
     * Get the authenticated user's upcoming deadlines.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Task>
     */
    #[Computed]
    public function upcomingTasks()
    {
        return Task::query()
            ->assignedTo(Auth::user())
            ->with('project')
            ->when(app(BusinessContext::class)->id(), fn ($query, $businessId) => $query->where('business_id', $businessId))
            ->where('status', '!=', TaskStatus::Completed->value)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '>=', today())
            ->orderBy('due_date')
            ->take(5)
            ->get();
    }

    /**
     * Get the most recently assigned tasks for the authenticated user.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Task>
     */
    #[Computed]
    public function recentlyAssigned()
    {
        return Task::query()
            ->assignedTo(Auth::user())
            ->with('project')
            ->when(app(BusinessContext::class)->id(), fn ($query, $businessId) => $query->where('business_id', $businessId))
            ->latest()
            ->take(5)
            ->get();
    }

    /**
     * Get the tutorial that should introduce TaskFlow to this user.
     */
    #[Computed]
    public function onboardingTutorial(): ?Tutorial
    {
        $user = auth()->user();

        if (! LearningSettings::tutorialsEnabled()
            || ! LearningSettings::autoIntroduceTutorials()
            || ! $user->wantsTutorials()
            || ! $user->wantsTutorialAutoIntro()
            || $user->hasDismissedOnboardingPrompt()
            || $user->tutorialProgress()->exists()) {
            return null;
        }

        return Tutorial::query()
            ->active()
            ->where('auto_introduce', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->first(fn (Tutorial $tutorial) => $tutorial->isAvailableTo($user)
                && $tutorial->visibleStepsFor($user)->isNotEmpty());
    }

    /**
     * Dismiss the dashboard onboarding prompt.
     */
    public function dismissOnboardingPrompt(): void
    {
        auth()->user()->dismissOnboardingPrompt();

        Flux::toast(variant: 'success', text: __('Onboarding prompt dismissed. You can still launch tours from your tutorial settings.'));
    }
}; ?>

@php
    $user = auth()->user();
    $isAdmin = $user->isAdmin();
    $stats = $isAdmin ? $this->adminStats : $this->myStats;
    $firstName = Str::before($user->name, ' ');
    $greeting = match (true) {
        now()->hour < 12 => __('Good morning'),
        now()->hour < 18 => __('Good afternoon'),
        default => __('Good evening'),
    };
    $totalTasks = $isAdmin ? $stats['tasks'] : $stats['total'];
    $openTasks = $isAdmin ? $stats['open'] : $stats['total'] - $stats['completed'];
    $onboardingTutorial = $this->onboardingTutorial;
    $knowledgeBaseEnabled = LearningSettings::knowledgeBaseEnabled();
    $statusColors = [
        TaskStatus::Pending->value => 'bg-zinc-300 dark:bg-zinc-500',
        TaskStatus::InProgress->value => 'bg-blue-400',
        TaskStatus::Completed->value => 'bg-mint-400',
        TaskStatus::Blocked->value => 'bg-red-400',
    ];

    if ($isAdmin) {
        $summary = $stats['overdue'] > 0
            ? __('You have :tasks across :projects, including :overdue.', [
                'tasks' => trans_choice(':count open task|:count open tasks', $openTasks),
                'projects' => trans_choice(':count project|:count projects', $stats['projects']),
                'overdue' => trans_choice(':count overdue task|:count overdue tasks', $stats['overdue']),
            ])
            : __('You have :tasks across :projects. Everything is on track.', [
                'tasks' => trans_choice(':count open task|:count open tasks', $openTasks),
                'projects' => trans_choice(':count project|:count projects', $stats['projects']),
            ]);
    } else {
        $summary = $stats['overdue'] > 0
            ? __('You have :tasks, including :overdue.', [
                'tasks' => trans_choice(':count assigned task|:count assigned tasks', $stats['total']),
                'overdue' => trans_choice(':count overdue task|:count overdue tasks', $stats['overdue']),
            ])
            : __('You have :tasks. You are all caught up on deadlines.', [
                'tasks' => trans_choice(':count assigned task|:count assigned tasks', $stats['total']),
            ]);
    }
@endphp

<div class="space-y-6">
    <section class="tf-hero relative overflow-hidden rounded-3xl p-6 text-white shadow-lg sm:p-8">
        <div class="tf-hero-mesh pointer-events-none absolute inset-0"></div>
        <div class="pointer-events-none absolute -top-20 -right-16 size-64 rounded-full bg-mint-300/20 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-24 left-1/3 size-56 rounded-full bg-white/10 blur-3xl"></div>

        <div class="relative flex flex-col gap-7 lg:flex-row lg:items-center lg:justify-between">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-semibold tracking-[0.14em] uppercase backdrop-blur-sm">
                        <span class="relative flex size-1.5">
                            <span class="absolute inline-flex size-full animate-ping rounded-full bg-mint-300 opacity-75"></span>
                            <span class="relative inline-flex size-1.5 rounded-full bg-mint-300"></span>
                        </span>
                        {{ now()->format('l, F j, Y') }}
                    </span>

                    <span class="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-semibold tracking-[0.14em] uppercase backdrop-blur-sm">
                        <flux:icon name="sparkles" variant="micro" class="size-3 text-mint-200" />
                        {{ $isAdmin ? __('Admin view') : __('Personal view') }}
                    </span>
                </div>

                <h1 class="mt-4 text-3xl font-semibold tracking-tight sm:text-4xl">
                    {{ $greeting }}, {{ $firstName }}
                </h1>

                <p class="mt-2 max-w-2xl text-sm leading-6 text-white/70">
                    {{ $summary }}
                </p>
            </div>

            @if ($isAdmin)
                <div class="flex flex-wrap items-center gap-2">
                    <flux:button
                        :href="route('tasks.create')"
                        variant="primary"
                        icon="plus"
                        class="bg-white! text-brand-700! hover:bg-brand-50! dark:bg-white! dark:text-brand-700!"
                        wire:navigate
                    >
                        {{ __('New Task') }}
                    </flux:button>
                    <flux:button
                        :href="route('reports.index')"
                        variant="ghost"
                        icon="chart-bar"
                        class="border border-white/20! text-white! hover:bg-white/10!"
                        wire:navigate
                    >
                        {{ __('Reports') }}
                    </flux:button>
                </div>
            @else
                <div class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:flex-wrap sm:items-center">
                    @if ($stats['overdue'] > 0)
                        <flux:button
                            :href="route('my-tasks.index', ['overdue' => 1])"
                            variant="ghost"
                            icon="exclamation-triangle"
                            class="w-full border border-white/20! text-white! hover:bg-white/10! sm:w-auto"
                            wire:navigate
                        >
                            {{ __('Review overdue') }}
                        </flux:button>
                    @endif
                    <flux:button
                        :href="route('my-tasks.index')"
                        variant="primary"
                        icon="clipboard-document-list"
                        class="w-full bg-white! text-brand-700! hover:bg-brand-50! sm:w-auto dark:bg-white! dark:text-brand-700!"
                        wire:navigate
                    >
                        {{ __('View My Tasks') }}
                    </flux:button>
                </div>
            @endif
        </div>
    </section>

    @if ($onboardingTutorial)
        <section class="tf-panel border-brand-200/80 bg-gradient-to-br from-brand-50/80 to-mint-50/40 dark:border-brand-500/20 dark:from-brand-500/10 dark:to-mint-500/5">
            <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-3">
                    <span class="tf-icon-tile-brand size-11">
                        <flux:icon name="sparkles" variant="micro" class="size-5" />
                    </span>

                    <div>
                        <p class="tf-eyebrow">{{ __('Welcome tour') }}</p>
                        <p class="mt-1 text-sm font-semibold text-zinc-900 dark:text-white">{{ $onboardingTutorial->title }}</p>
                        <p class="mt-0.5 max-w-xl text-sm text-zinc-600 dark:text-zinc-300">
                            {{ $onboardingTutorial->description ?: __('A short walkthrough of the places you will use most.') }}
                        </p>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <flux:button :href="route('help.tutorials.start', $onboardingTutorial)" variant="primary" icon="play" wire:navigate>
                        {{ __('Take the tour') }}
                    </flux:button>
                    <flux:button wire:click="dismissOnboardingPrompt" variant="ghost" icon="x-mark">
                        {{ __('Dismiss') }}
                    </flux:button>
                </div>
            </div>
        </section>
    @endif

    @if ($isAdmin)
        <section aria-labelledby="admin-statistics">
            <flux:heading id="admin-statistics" class="sr-only">{{ __('Administrator statistics') }}</flux:heading>

            <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
                <x-stat-card :label="__('Total Users')" :value="$stats['users']" icon="users" tone="purple">
                    <x-slot:footer>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="size-1.5 rounded-full bg-emerald-500"></span>
                            {{ __(':count active', ['count' => $stats['active_users']]) }}
                        </span>
                    </x-slot:footer>
                </x-stat-card>

                <x-stat-card :label="__('Total Projects')" :value="$stats['projects']" icon="folder" tone="brand">
                    <x-slot:footer>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __(':count active', ['count' => $stats['active_projects']]) }}
                        </span>
                    </x-slot:footer>
                </x-stat-card>

                <x-stat-card :label="__('Total Tasks')" :value="$stats['tasks']" icon="clipboard-document-list" tone="mint">
                    <x-slot:footer>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="size-1.5 rounded-full bg-mint-500"></span>
                            {{ __(':count completed', ['count' => $stats['completed']]) }}
                        </span>
                    </x-slot:footer>
                </x-stat-card>

                <x-stat-card :label="__('Overdue Tasks')" :value="$stats['overdue']" icon="exclamation-triangle" tone="red">
                    <x-slot:footer>
                        <span class="inline-flex items-center gap-1.5">
                            <span @class([
                                'size-1.5 rounded-full',
                                'bg-red-500' => $stats['overdue'] > 0,
                                'bg-emerald-500' => $stats['overdue'] === 0,
                            ])></span>
                            {{ $stats['overdue'] > 0 ? __('Need attention') : __('All clear') }}
                        </span>
                    </x-slot:footer>
                </x-stat-card>
            </div>
        </section>
    @else
        <section aria-labelledby="my-statistics">
            <flux:heading id="my-statistics" class="sr-only">{{ __('My task statistics') }}</flux:heading>

            <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3 xl:grid-cols-5">
                <x-stat-card :label="__('My Tasks')" :value="$stats['total']" icon="clipboard-document-list" tone="brand">
                    <x-slot:footer>{{ __('All assigned work') }}</x-slot:footer>
                </x-stat-card>

                <x-stat-card :label="__('Pending')" :value="$stats['pending']" icon="clock">
                    <x-slot:footer>{{ __('Waiting to start') }}</x-slot:footer>
                </x-stat-card>

                <x-stat-card :label="__('In Progress')" :value="$stats['in_progress']" icon="arrow-path" tone="blue">
                    <x-slot:footer>{{ __('Currently underway') }}</x-slot:footer>
                </x-stat-card>

                <x-stat-card :label="__('Completed')" :value="$stats['completed']" icon="check-circle" tone="mint">
                    <x-slot:footer>{{ __('Finished tasks') }}</x-slot:footer>
                </x-stat-card>

                <x-stat-card :label="__('Overdue')" :value="$stats['overdue']" icon="exclamation-triangle" tone="red">
                    <x-slot:footer>
                        <span class="inline-flex items-center gap-1.5">
                            <span @class([
                                'size-1.5 rounded-full',
                                'bg-red-500' => $stats['overdue'] > 0,
                                'bg-emerald-500' => $stats['overdue'] === 0,
                            ])></span>
                            {{ $stats['overdue'] > 0 ? __('Need attention') : __('All clear') }}
                        </span>
                    </x-slot:footer>
                </x-stat-card>
            </div>
        </section>
    @endif

    <section id="quick-actions" class="tf-panel">
        <div class="tf-panel-header">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile-brand">
                    <flux:icon name="bolt" variant="micro" class="size-5" />
                </span>
                <div>
                    <flux:heading size="sm" level="2">{{ __('Quick actions') }}</flux:heading>
                    <flux:text class="text-sm">{{ __('The things you can do right now, based on your role and permissions.') }}</flux:text>
                </div>
            </div>
        </div>

        <div class="grid gap-2 p-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @can('create', \App\Models\Task::class)
                <a href="{{ route('tasks.create') }}" wire:navigate class="group flex items-center gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/50 p-3 transition hover:border-brand-200 hover:bg-white dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-brand-500/30 dark:hover:bg-white/[0.05]">
                    <span class="tf-icon-tile-brand size-9"><flux:icon name="plus" variant="micro" class="size-4" /></span>
                    <span class="text-sm font-semibold text-zinc-900 group-hover:text-brand-700 dark:text-white dark:group-hover:text-brand-300">{{ __('New task') }}</span>
                </a>
            @endcan

            @can('create', \App\Models\Project::class)
                <a href="{{ route('projects.create') }}" wire:navigate class="group flex items-center gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/50 p-3 transition hover:border-brand-200 hover:bg-white dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-brand-500/30 dark:hover:bg-white/[0.05]">
                    <span class="tf-icon-tile-brand size-9"><flux:icon name="folder-plus" variant="micro" class="size-4" /></span>
                    <span class="text-sm font-semibold text-zinc-900 group-hover:text-brand-700 dark:text-white dark:group-hover:text-brand-300">{{ __('New project') }}</span>
                </a>
            @endcan

            @can('create', \App\Models\Board::class)
                <a href="{{ route('boards.create') }}" wire:navigate class="group flex items-center gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/50 p-3 transition hover:border-brand-200 hover:bg-white dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-brand-500/30 dark:hover:bg-white/[0.05]">
                    <span class="tf-icon-tile-brand size-9"><flux:icon name="view-columns" variant="micro" class="size-4" /></span>
                    <span class="text-sm font-semibold text-zinc-900 group-hover:text-brand-700 dark:text-white dark:group-hover:text-brand-300">{{ __('New board') }}</span>
                </a>
            @endcan

            <a href="{{ route('my-tasks.index') }}" wire:navigate class="group flex items-center gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/50 p-3 transition hover:border-brand-200 hover:bg-white dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-brand-500/30 dark:hover:bg-white/[0.05]">
                <span class="tf-icon-tile-mint size-9"><flux:icon name="clipboard-document-list" variant="micro" class="size-4" /></span>
                <span class="text-sm font-semibold text-zinc-900 group-hover:text-brand-700 dark:text-white dark:group-hover:text-brand-300">{{ __('My tasks') }}</span>
            </a>

            @can('manage-users')
                <a href="{{ route('users.index') }}" wire:navigate class="group flex items-center gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/50 p-3 transition hover:border-brand-200 hover:bg-white dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-brand-500/30 dark:hover:bg-white/[0.05]">
                    <span class="tf-icon-tile-brand size-9"><flux:icon name="users" variant="micro" class="size-4" /></span>
                    <span class="text-sm font-semibold text-zinc-900 group-hover:text-brand-700 dark:text-white dark:group-hover:text-brand-300">{{ __('Manage users') }}</span>
                </a>
            @endcan

            @can('view-reports')
                <a href="{{ route('reports.index') }}" wire:navigate class="group flex items-center gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/50 p-3 transition hover:border-brand-200 hover:bg-white dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-brand-500/30 dark:hover:bg-white/[0.05]">
                    <span class="tf-icon-tile-mint size-9"><flux:icon name="chart-bar" variant="micro" class="size-4" /></span>
                    <span class="text-sm font-semibold text-zinc-900 group-hover:text-brand-700 dark:text-white dark:group-hover:text-brand-300">{{ __('View reports') }}</span>
                </a>
            @endcan

            @can('manage-learning')
                <a href="{{ route('learning.settings') }}" wire:navigate class="group flex items-center gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/50 p-3 transition hover:border-brand-200 hover:bg-white dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-brand-500/30 dark:hover:bg-white/[0.05]">
                    <span class="tf-icon-tile-amber size-9"><flux:icon name="academic-cap" variant="micro" class="size-4" /></span>
                    <span class="text-sm font-semibold text-zinc-900 group-hover:text-brand-700 dark:text-white dark:group-hover:text-brand-300">{{ __('Learning settings') }}</span>
                </a>
            @endcan

            @if ($knowledgeBaseEnabled || $user->can('manage-learning'))
                <a href="{{ route('help.index') }}" wire:navigate class="group flex items-center gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/50 p-3 transition hover:border-brand-200 hover:bg-white dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-brand-500/30 dark:hover:bg-white/[0.05]">
                    <span class="tf-icon-tile-amber size-9"><flux:icon name="question-mark-circle" variant="micro" class="size-4" /></span>
                    <span class="text-sm font-semibold text-zinc-900 group-hover:text-brand-700 dark:text-white dark:group-hover:text-brand-300">{{ __('Help Centre') }}</span>
                </a>
            @endif
        </div>
    </section>

    <section id="task-pipeline" class="tf-panel">
        <div class="tf-panel-header">
            <div class="flex items-start gap-3">
                <span class="tf-icon-tile-brand">
                    <flux:icon name="chart-bar" variant="micro" class="size-5" />
                </span>

                <div>
                    <flux:heading size="sm" level="2">{{ $isAdmin ? __('Task pipeline') : __('Task breakdown') }}</flux:heading>
                    <flux:text class="mt-0.5 text-sm">
                        {{ $isAdmin
                            ? __('How work is distributed across the team.')
                            : __('Your assigned work at a glance.') }}
                    </flux:text>
                </div>
            </div>

            <flux:button
                :href="$isAdmin ? route('tasks.index') : route('my-tasks.index')"
                variant="ghost"
                size="sm"
                icon-trailing="arrow-right"
                wire:navigate
            >
                {{ $isAdmin ? __('Open board') : __('View my tasks') }}
            </flux:button>
        </div>

        <div class="tf-panel-body">
            <div class="flex h-3 w-full overflow-hidden rounded-full bg-zinc-100 dark:bg-white/10">
                @foreach (TaskStatus::cases() as $taskStatus)
                    @php($statusCount = $stats[$taskStatus->value] ?? 0)

                    @if ($statusCount > 0)
                        <div
                            class="{{ $statusColors[$taskStatus->value] }} h-full transition-all duration-500"
                            style="width: {{ $totalTasks > 0 ? ($statusCount / $totalTasks) * 100 : 0 }}%"
                            title="{{ $taskStatus->label() }}: {{ $statusCount }}"
                        ></div>
                    @endif
                @endforeach
            </div>

            <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach (TaskStatus::cases() as $taskStatus)
                    <div @class([
                        'flex items-center justify-between gap-2 rounded-xl border border-zinc-100 bg-zinc-50/70 px-3 py-2.5 dark:border-white/5 dark:bg-white/[0.03]',
                        'opacity-55' => ($stats[$taskStatus->value] ?? 0) === 0,
                    ])>
                        <x-status-badge :status="$taskStatus" />
                        <span class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $stats[$taskStatus->value] ?? 0 }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    @if ($isAdmin)
        <div class="grid gap-6 xl:grid-cols-2">
            <section id="recent-projects" class="tf-panel">
                <div class="tf-panel-header">
                    <div class="flex items-center gap-3">
                        <span class="tf-icon-tile-brand">
                            <flux:icon name="folder" variant="micro" class="size-5" />
                        </span>

                        <div>
                            <flux:heading size="sm" level="2">{{ __('Recent Projects') }}</flux:heading>
                            <flux:text class="text-sm">{{ __('Latest initiatives across the workspace.') }}</flux:text>
                        </div>
                    </div>

                    <flux:button :href="route('projects.index')" variant="ghost" size="sm" icon-trailing="arrow-right" wire:navigate>
                        {{ __('View all') }}
                    </flux:button>
                </div>

                @if ($this->recentProjects->isEmpty())
                    <div class="p-5">
                        <x-empty-state
                            icon="folder"
                            :heading="__('No projects yet')"
                            :description="__('Create your first project to start organizing work.')"
                        >
                            <x-slot:action>
                                <flux:button :href="route('projects.create')" variant="primary" size="sm" icon="plus" wire:navigate>
                                    {{ __('Create Project') }}
                                </flux:button>
                            </x-slot:action>
                        </x-empty-state>
                    </div>
                @else
                    <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                        @foreach ($this->recentProjects as $project)
                            @php($progress = $project->tasks_count > 0 ? (int) round(($project->completed_tasks_count / $project->tasks_count) * 100) : 0)

                            <li wire:key="recent-project-{{ $project->id }}" class="px-5 py-4 transition-colors hover:bg-brand-50/40 dark:hover:bg-white/[0.03]">
                                <div class="flex items-start gap-3">
                                    <span class="tf-icon-tile size-9">
                                        <flux:icon name="folder" variant="micro" class="size-4.5" />
                                    </span>

                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <a href="{{ route('projects.edit', $project) }}" wire:navigate class="truncate text-sm font-semibold text-zinc-900 transition hover:text-brand-600 dark:text-white dark:hover:text-brand-300">
                                                {{ $project->name }}
                                            </a>
                                            <x-status-badge :status="$project->status" />
                                        </div>

                                        <div class="mt-1.5 flex items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                                            <flux:avatar :initials="$project->owner->initials()" size="xs" class="ring-2 ring-white dark:ring-zinc-900" />
                                            <span class="truncate">{{ $project->owner->name }}</span>
                                            <span class="text-zinc-300 dark:text-zinc-600">&middot;</span>
                                            <span class="shrink-0">{{ trans_choice(':count task|:count tasks', $project->tasks_count) }}</span>
                                        </div>

                                        <div class="mt-3 flex items-center gap-3">
                                            <div
                                                class="tf-progress flex-1"
                                                role="progressbar"
                                                aria-valuenow="{{ $progress }}"
                                                aria-valuemin="0"
                                                aria-valuemax="100"
                                                aria-label="{{ __(':name progress', ['name' => $project->name]) }}"
                                            >
                                                <div style="width: {{ $progress }}%"></div>
                                            </div>
                                            <span class="shrink-0 text-xs font-semibold text-zinc-500 dark:text-zinc-400">{{ $progress }}%</span>
                                        </div>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section id="recent-tasks" class="tf-panel">
                <div class="tf-panel-header">
                    <div class="flex items-center gap-3">
                        <span class="tf-icon-tile-mint">
                            <flux:icon name="clipboard-document-list" variant="micro" class="size-5" />
                        </span>

                        <div>
                            <flux:heading size="sm" level="2">{{ __('Recent Tasks') }}</flux:heading>
                            <flux:text class="text-sm">{{ __('The newest work items in TaskFlow.') }}</flux:text>
                        </div>
                    </div>

                    <flux:button :href="route('tasks.index')" variant="ghost" size="sm" icon-trailing="arrow-right" wire:navigate>
                        {{ __('View all') }}
                    </flux:button>
                </div>

                @if ($this->recentTasks->isEmpty())
                    <div class="p-5">
                        <x-empty-state
                            icon="clipboard-document-list"
                            :heading="__('No tasks yet')"
                            :description="__('Tasks you create will appear here.')"
                        />
                    </div>
                @else
                    <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                        @foreach ($this->recentTasks as $task)
                            <li wire:key="recent-task-{{ $task->id }}" class="flex items-center gap-3 px-5 py-4 transition-colors hover:bg-brand-50/40 dark:hover:bg-white/[0.03]">
                                <span class="tf-icon-tile size-9">
                                    <flux:icon name="clipboard-document-list" variant="micro" class="size-4.5" />
                                </span>

                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <a href="{{ route('tasks.show', $task) }}" wire:navigate class="truncate text-sm font-semibold text-zinc-900 transition hover:text-brand-600 dark:text-white dark:hover:text-brand-300">
                                            {{ $task->title }}
                                        </a>
                                        <x-status-badge :status="$task->status" />
                                    </div>

                                    <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                        <span class="inline-flex items-center gap-1">
                                            <flux:icon name="folder" variant="micro" class="size-3.5" />
                                            {{ $task->project->name }}
                                        </span>

                                        <span class="inline-flex items-center gap-1">
                                            <flux:icon name="user" variant="micro" class="size-3.5" />
                                            {{ $task->assignedUser?->name ?? __('Unassigned') }}
                                        </span>

                                        @if ($task->due_date)
                                            <span @class([
                                                'inline-flex items-center gap-1',
                                                'font-medium text-red-600 dark:text-red-400' => $task->isOverdue(),
                                            ])>
                                                <flux:icon name="calendar-days" variant="micro" class="size-3.5" />
                                                {{ $task->due_date->format('M j, Y') }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    @else
        <div class="grid gap-6 xl:grid-cols-2">
            <section id="upcoming-deadlines" class="tf-panel">
                <div class="tf-panel-header">
                    <div class="flex items-center gap-3">
                        <span class="tf-icon-tile-amber">
                            <flux:icon name="calendar-days" variant="micro" class="size-5" />
                        </span>

                        <div>
                            <flux:heading size="sm" level="2">{{ __('Upcoming Deadlines') }}</flux:heading>
                            <flux:text class="text-sm">{{ __('The next dates on your calendar.') }}</flux:text>
                        </div>
                    </div>

                    <flux:button :href="route('my-tasks.index')" variant="ghost" size="sm" icon-trailing="arrow-right" wire:navigate>
                        {{ __('View all') }}
                    </flux:button>
                </div>

                @if ($this->upcomingTasks->isEmpty())
                    <div class="p-5">
                        <x-empty-state
                            icon="calendar-days"
                            :heading="__('No upcoming deadlines')"
                            :description="__('You have no tasks with an upcoming due date.')"
                        />
                    </div>
                @else
                    <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                        @foreach ($this->upcomingTasks as $task)
                            <li wire:key="upcoming-task-{{ $task->id }}" class="flex items-center gap-3 px-5 py-4 transition-colors hover:bg-brand-50/40 dark:hover:bg-white/[0.03]">
                                <div class="flex w-12 shrink-0 flex-col items-center rounded-xl border border-brand-100 bg-gradient-to-b from-brand-50 to-white py-1.5 dark:border-brand-500/20 dark:from-brand-500/10 dark:to-transparent">
                                    <span class="text-[10px] font-semibold tracking-wide text-brand-500 uppercase dark:text-brand-300">
                                        {{ $task->due_date->format('M') }}
                                    </span>
                                    <span class="text-lg leading-none font-semibold text-brand-800 dark:text-white">
                                        {{ $task->due_date->format('j') }}
                                    </span>
                                </div>

                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('tasks.show', $task) }}" wire:navigate class="block truncate text-sm font-semibold text-zinc-900 transition hover:text-brand-600 dark:text-white dark:hover:text-brand-300">
                                        {{ $task->title }}
                                    </a>

                                    <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                        <span class="truncate">{{ $task->project->name }}</span>
                                        <span class="text-zinc-300 dark:text-zinc-600">&middot;</span>
                                        <span class="inline-flex items-center gap-1">
                                            <flux:icon name="clock" variant="micro" class="size-3.5" />
                                            {{ $task->due_date->diffForHumans(['parts' => 1]) }}
                                        </span>
                                    </div>
                                </div>

                                <x-status-badge :status="$task->status" />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section id="recently-assigned" class="tf-panel">
                <div class="tf-panel-header">
                    <div class="flex items-center gap-3">
                        <span class="tf-icon-tile-brand">
                            <flux:icon name="clipboard-document-check" variant="micro" class="size-5" />
                        </span>

                        <div>
                            <flux:heading size="sm" level="2">{{ __('Recently Assigned') }}</flux:heading>
                            <flux:text class="text-sm">{{ __('Work recently routed to you.') }}</flux:text>
                        </div>
                    </div>

                    <flux:button :href="route('my-tasks.index')" variant="ghost" size="sm" icon-trailing="arrow-right" wire:navigate>
                        {{ __('View all') }}
                    </flux:button>
                </div>

                @if ($this->recentlyAssigned->isEmpty())
                    <div class="p-5">
                        <x-empty-state
                            icon="inbox"
                            :heading="__('No assigned tasks')"
                            :description="__('Tasks assigned to you will appear here.')"
                        />
                    </div>
                @else
                    <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                        @foreach ($this->recentlyAssigned as $task)
                            <li wire:key="assigned-task-{{ $task->id }}" class="flex items-center gap-3 px-5 py-4 transition-colors hover:bg-brand-50/40 dark:hover:bg-white/[0.03]">
                                <span class="tf-icon-tile size-9">
                                    <flux:icon name="clipboard-document-check" variant="micro" class="size-4.5" />
                                </span>

                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <a href="{{ route('tasks.show', $task) }}" wire:navigate class="truncate text-sm font-semibold text-zinc-900 transition hover:text-brand-600 dark:text-white dark:hover:text-brand-300">
                                            {{ $task->title }}
                                        </a>
                                        <x-status-badge :status="$task->status" />
                                    </div>

                                    <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                        <span class="inline-flex items-center gap-1">
                                            <flux:icon name="folder" variant="micro" class="size-3.5" />
                                            {{ $task->project->name }}
                                        </span>

                                        @if ($task->due_date)
                                            <span @class([
                                                'inline-flex items-center gap-1',
                                                'font-medium text-red-600 dark:text-red-400' => $task->isOverdue(),
                                            ])>
                                                <flux:icon name="calendar-days" variant="micro" class="size-3.5" />
                                                {{ __('Due :date', ['date' => $task->due_date->format('M j, Y')]) }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    @endif
</div>
