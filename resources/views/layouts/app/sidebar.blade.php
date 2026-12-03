<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="tf-app-bg min-h-screen text-zinc-900 antialiased dark:text-zinc-100">
        @php
            $currentBusiness = $currentBusiness ?? null;
            $availableBusinesses = $availableBusinesses ?? collect();
            $unreadNotifications = auth()->user()->unreadNotifications()->count();
        @endphp

        <flux:sidebar
            sticky
            collapsible="mobile"
            class="border-e border-zinc-200/60 bg-white/70 backdrop-blur-xl dark:border-white/10 dark:bg-zinc-950/70"
        >
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            @if ($currentBusiness !== null)
                <div class="px-2">
                    @if ($availableBusinesses->count() > 1)
                        <flux:dropdown position="bottom" align="start" class="w-full">
                            <flux:button variant="ghost" icon="building-office" icon-trailing="chevron-up-down" class="w-full justify-start">
                                <span class="truncate">{{ $currentBusiness->name }}</span>
                            </flux:button>

                            <flux:menu>
                                <flux:menu.heading>{{ __('Switch business') }}</flux:menu.heading>

                                @foreach ($availableBusinesses as $business)
                                    <form method="POST" action="{{ route('businesses.switch', $business) }}" class="w-full">
                                        @csrf
                                        <flux:menu.item as="button" type="submit" icon="building-office" class="w-full cursor-pointer">
                                            {{ $business->name }}
                                        </flux:menu.item>
                                    </form>
                                @endforeach

                                @can('viewAny', \App\Models\Business::class)
                                    <flux:menu.separator />
                                    <flux:menu.item :href="route('businesses.index')" icon="cog" wire:navigate>
                                        {{ __('Manage businesses') }}
                                    </flux:menu.item>
                                @endcan
                            </flux:menu>
                        </flux:dropdown>
                    @else
                        <div class="flex items-center gap-2 rounded-xl bg-brand-50/70 px-3 py-2 text-sm font-semibold text-brand-800 dark:bg-brand-500/10 dark:text-brand-200">
                            <flux:icon name="building-office" variant="micro" class="size-4" />
                            <span class="truncate">{{ $currentBusiness->name }}</span>
                        </div>
                    @endif
                </div>
            @endif

            @can('create', \App\Models\Task::class)
                <div class="px-2">
                    <flux:button :href="route('tasks.create')" variant="primary" icon="plus" class="w-full" wire:navigate>
                        {{ __('New task') }}
                    </flux:button>
                </div>
            @endcan

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Workspace')" class="grid gap-1">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate data-tutorial="nav-dashboard">
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="clipboard-document-list" :href="route('my-tasks.index')" :current="request()->routeIs('my-tasks.*')" wire:navigate data-tutorial="nav-my-tasks">
                        {{ __('My Tasks') }}
                    </flux:sidebar.item>

                    @can('viewAny', \App\Models\Board::class)
                        <flux:sidebar.item icon="view-columns" :href="route('boards.index')" :current="request()->routeIs('boards.*')" wire:navigate data-tutorial="nav-boards">
                            {{ __('Boards') }}
                        </flux:sidebar.item>
                    @endcan

                    <flux:sidebar.item icon="bell" :href="route('notifications.index')" :current="request()->routeIs('notifications.index')" wire:navigate>
                        <span class="flex w-full items-center justify-between gap-2">
                            <span>{{ __('Notifications') }}</span>
                            @if ($unreadNotifications > 0)
                                <span class="inline-flex min-w-5 items-center justify-center rounded-full bg-brand-500 px-1.5 py-0.5 text-[10px] font-bold text-white">
                                    {{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}
                                </span>
                            @endif
                        </span>
                    </flux:sidebar.item>

                    @if (\App\Support\LearningSettings::knowledgeBaseEnabled() || auth()->user()->can('manage-learning'))
                        <flux:sidebar.item icon="question-mark-circle" :href="route('help.index')" :current="request()->routeIs('help.*')" wire:navigate data-tutorial="nav-help">
                            {{ __('Help Centre') }}
                        </flux:sidebar.item>
                    @endif
                </flux:sidebar.group>

                <flux:sidebar.group :heading="__('Management')" class="mt-4 grid gap-1">
                    @can('viewAny', \App\Models\Business::class)
                        <flux:sidebar.item icon="building-office-2" :href="route('businesses.index')" :current="request()->routeIs('businesses.*')" wire:navigate>
                            {{ __('Businesses') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('viewAny', \App\Models\Project::class)
                        <flux:sidebar.item icon="folder" :href="route('projects.index')" :current="request()->routeIs('projects.*')" wire:navigate data-tutorial="nav-projects">
                            {{ __('Projects') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('viewAny', \App\Models\Task::class)
                        <flux:sidebar.item icon="clipboard-document-check" :href="route('tasks.index')" :current="request()->routeIs('tasks.*')" wire:navigate data-tutorial="nav-tasks">
                            {{ __('Tasks') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('viewAny', \App\Models\User::class)
                        <flux:sidebar.item icon="users" :href="route('users.index')" :current="request()->routeIs('users.*')" wire:navigate data-tutorial="nav-users">
                            {{ __('Users') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('view-reports')
                        <flux:sidebar.item icon="chart-bar" :href="route('reports.index')" :current="request()->routeIs('reports.*')" wire:navigate data-tutorial="nav-reports">
                            {{ __('Reports') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>

                @can('manage-learning')
                    <flux:sidebar.group :heading="__('Learning')" class="mt-4 grid gap-1">
                        <flux:sidebar.item icon="book-open" :href="route('learning.articles.index')" :current="request()->routeIs('learning.articles.*')" wire:navigate>
                            {{ __('Articles') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="folder" :href="route('learning.categories.index')" :current="request()->routeIs('learning.categories.*')" wire:navigate>
                            {{ __('Categories') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="play-circle" :href="route('learning.tutorials.index')" :current="request()->routeIs('learning.tutorials.*')" wire:navigate>
                            {{ __('Tutorials') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="academic-cap" :href="route('learning.settings')" :current="request()->routeIs('learning.settings')" wire:navigate>
                            {{ __('Learning settings') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan
            </flux:sidebar.nav>

            <flux:spacer />

            @can('create', \App\Models\Task::class)
                <div class="mx-2 mb-3 rounded-2xl border border-brand-100 bg-gradient-to-br from-brand-50 to-mint-50/60 p-3 dark:border-brand-500/20 dark:from-brand-500/10 dark:to-mint-500/5">
                    <div class="flex items-center gap-2">
                        <span class="flex size-7 items-center justify-center rounded-lg bg-white/80 text-brand-600 shadow-xs dark:bg-white/10 dark:text-brand-300">
                            <flux:icon name="sparkles" variant="micro" class="size-4" />
                        </span>
                        <p class="text-[11px] font-semibold text-brand-800 dark:text-brand-200">{{ __('Flow tip') }}</p>
                    </div>
                    <p class="mt-2 text-[11px] leading-4 text-brand-700/70 dark:text-brand-200/70">
                        {{ __('Drag any card between columns to update its status instantly.') }}
                    </p>
                </div>
            @endcan

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Account')" class="grid gap-1">
                    <flux:sidebar.item icon="cog" :href="route('profile.edit')" :current="request()->routeIs('profile.*', 'security.*', 'appearance.*', 'notifications.edit')" wire:navigate>
                        {{ __('Settings') }}
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="play-circle" :href="route('tutorials.edit')" :current="request()->routeIs('tutorials.edit')" wire:navigate>
                        {{ __('Tutorials') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" :showTeam="false" />
        </flux:sidebar>

        <!-- Mobile navigation -->
        <flux:header class="sticky top-0 z-30 border-b border-zinc-200/60 bg-white/80 backdrop-blur-xl lg:hidden dark:border-white/10 dark:bg-zinc-950/80">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <x-app-logo href="{{ route('dashboard') }}" wire:navigate />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-3 rounded-xl bg-brand-50/60 px-2 py-2 text-start text-sm dark:bg-brand-500/10">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('notifications.index')" icon="bell" wire:navigate>
                            {{ __('Notifications') }}
                        </flux:menu.item>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer text-red-600! dark:text-red-400!"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        <flux:main container class="min-w-0">
            <header class="mb-6 hidden items-center gap-4 rounded-2xl border border-white/70 bg-white/70 px-4 py-3 shadow-sm backdrop-blur-xl lg:flex dark:border-white/10 dark:bg-zinc-900/60">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-brand-50 text-brand-600 ring-1 ring-brand-100 dark:bg-brand-500/10 dark:text-brand-300 dark:ring-brand-500/20">
                        <flux:icon name="bolt" variant="micro" class="size-4" />
                    </span>

                    <div class="min-w-0">
                        <p class="text-[10px] font-semibold tracking-[0.16em] text-zinc-400 uppercase dark:text-zinc-500">
                            {{ $currentBusiness?->name ?? config('app.name') }} / {{ __('Workspace') }}
                        </p>
                        <p class="truncate text-sm font-semibold text-zinc-800 dark:text-zinc-100">{{ $title ?? __('Dashboard') }}</p>
                    </div>
                </div>

                <flux:spacer />

                <span class="hidden items-center gap-1.5 text-xs font-medium text-zinc-400 xl:flex dark:text-zinc-500">
                    <flux:icon name="calendar-days" variant="micro" class="size-4" />
                    {{ now()->format('D, M j') }}
                </span>

                <flux:button :href="route('notifications.index')" variant="ghost" size="sm" icon="bell" wire:navigate>
                    <span class="sr-only">{{ __('Notifications') }}</span>
                    @if ($unreadNotifications > 0)
                        <span class="inline-flex min-w-4 items-center justify-center rounded-full bg-brand-500 px-1 text-[10px] font-bold text-white">
                            {{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}
                        </span>
                    @endif
                </flux:button>

                <flux:badge :color="auth()->user()->role->color()" size="sm">{{ auth()->user()->role->label() }}</flux:badge>

                <flux:button :href="route('my-tasks.index')" variant="ghost" size="sm" icon="clipboard-document-list" wire:navigate>
                    {{ __('My Tasks') }}
                </flux:button>
            </header>

            {{ $slot }}
        </flux:main>

        <livewire:tutorial-player />

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
