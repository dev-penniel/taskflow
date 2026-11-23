<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="tf-app-bg min-h-screen text-zinc-900 antialiased dark:text-zinc-100">
        <flux:sidebar
            sticky
            collapsible="mobile"
            class="border-e border-zinc-200/60 bg-white/70 backdrop-blur-xl dark:border-white/10 dark:bg-zinc-950/70"
        >
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            @if (auth()->user()->isAdmin())
                <div class="px-2">
                    <flux:button :href="route('tasks.create')" variant="primary" icon="plus" class="w-full" wire:navigate>
                        {{ __('New task') }}
                    </flux:button>
                </div>
            @endif

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Workspace')" class="grid gap-1">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="clipboard-document-list" :href="route('my-tasks.index')" :current="request()->routeIs('my-tasks.*')" wire:navigate>
                        {{ __('My Tasks') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>

                @if (auth()->user()->isAdmin())
                    <flux:sidebar.group :heading="__('Administration')" class="mt-4 grid gap-1">
                        <flux:sidebar.item icon="folder" :href="route('projects.index')" :current="request()->routeIs('projects.*')" wire:navigate>
                            {{ __('Projects') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="clipboard-document-check" :href="route('tasks.index')" :current="request()->routeIs('tasks.*')" wire:navigate>
                            {{ __('Tasks') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="users" :href="route('users.index')" :current="request()->routeIs('users.*')" wire:navigate>
                            {{ __('Users') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="chart-bar" :href="route('reports.index')" :current="request()->routeIs('reports.*')" wire:navigate>
                            {{ __('Reports') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endif
            </flux:sidebar.nav>

            <flux:spacer />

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

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Account')" class="grid gap-1">
                    <flux:sidebar.item icon="cog" :href="route('profile.edit')" :current="request()->routeIs('profile.*', 'security.*', 'appearance.*')" wire:navigate>
                        {{ __('Settings') }}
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
                            {{ config('app.name') }} / {{ __('Workspace') }}
                        </p>
                        <p class="truncate text-sm font-semibold text-zinc-800 dark:text-zinc-100">{{ $title ?? __('Dashboard') }}</p>
                    </div>
                </div>

                <flux:spacer />

                <span class="hidden items-center gap-1.5 text-xs font-medium text-zinc-400 xl:flex dark:text-zinc-500">
                    <flux:icon name="calendar-days" variant="micro" class="size-4" />
                    {{ now()->format('D, M j') }}
                </span>

                <flux:badge :color="auth()->user()->role->color()" size="sm">{{ auth()->user()->role->label() }}</flux:badge>

                <flux:button :href="route('my-tasks.index')" variant="ghost" size="sm" icon="clipboard-document-list" wire:navigate>
                    {{ __('My Tasks') }}
                </flux:button>
            </header>

            {{ $slot }}
        </flux:main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
