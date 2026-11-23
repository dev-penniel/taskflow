<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ __('Welcome') }} - {{ config('app.name', 'TaskFlow') }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        <script>
            (() => {
                const appearance = localStorage.getItem('flux.appearance') || 'system';
                const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                if (appearance === 'dark' || (appearance === 'system' && prefersDark)) {
                    document.documentElement.classList.add('dark');
                }
            })();
        </script>

        @fonts
        @vite(['resources/css/app.css'])
    </head>
    <body class="tf-app-bg min-h-screen text-zinc-900 antialiased dark:text-zinc-100">
        <header class="sticky top-0 z-40 border-b border-white/50 bg-white/70 backdrop-blur-xl dark:border-white/10 dark:bg-zinc-950/60">
            <div class="mx-auto flex h-16 w-full max-w-7xl items-center gap-4 px-5 sm:px-8">
                <x-app-logo href="{{ route('home') }}" wire:navigate />

                <flux:spacer />

                <nav class="hidden items-center gap-6 text-sm font-medium text-zinc-500 md:flex dark:text-zinc-400">
                    <a href="#features" class="transition hover:text-brand-600 dark:hover:text-brand-300">{{ __('Features') }}</a>
                    <a href="#flow" class="transition hover:text-brand-600 dark:hover:text-brand-300">{{ __('How it works') }}</a>
                </nav>

                <div class="flex items-center gap-2">
                    @auth
                        <flux:button :href="route('dashboard')" variant="primary" icon-trailing="arrow-right" wire:navigate>
                            {{ __('Dashboard') }}
                        </flux:button>
                    @else
                        <flux:button :href="route('login')" variant="ghost" wire:navigate>
                            {{ __('Log in') }}
                        </flux:button>

                        @if (Route::has('register'))
                            <flux:button :href="route('register')" variant="primary" icon-trailing="arrow-right" wire:navigate>
                                {{ __('Get started') }}
                            </flux:button>
                        @endif
                    @endauth
                </div>
            </div>
        </header>

        <main>
            <section class="relative overflow-hidden">
                <div class="pointer-events-none absolute top-0 left-1/2 -z-10 h-[42rem] w-[72rem] -translate-x-1/2 rounded-full bg-gradient-to-br from-brand-200/40 via-white to-mint-200/30 blur-3xl dark:from-brand-500/10 dark:via-transparent dark:to-mint-500/10"></div>

                <div class="mx-auto grid w-full max-w-7xl items-center gap-14 px-5 py-16 sm:px-8 lg:grid-cols-[1.05fr_1fr] lg:py-24">
                    <div class="max-w-2xl">
                        <span class="inline-flex items-center gap-2 rounded-full border border-brand-200/70 bg-white/70 px-3 py-1.5 text-[10px] font-semibold tracking-[0.16em] text-brand-700 uppercase shadow-xs backdrop-blur-sm dark:border-brand-500/20 dark:bg-brand-500/10 dark:text-brand-200">
                            <span class="size-1.5 rounded-full bg-mint-400"></span>
                            {{ __('A calmer way to get things done') }}
                        </span>

                        <h1 class="mt-6 text-4xl leading-[1.05] font-semibold tracking-tight text-zinc-900 sm:text-6xl dark:text-white">
                            {{ __('Tasks that move at the') }}
                            <span class="text-brand-600 dark:text-brand-300">{{ __('speed of your team.') }}</span>
                        </h1>

                        <p class="mt-5 max-w-xl text-base leading-7 text-zinc-500 sm:text-lg dark:text-zinc-400">
                            {{ __('TaskFlow brings projects, tasks and deadlines into one soft, focused workspace — so everyone knows what matters next.') }}
                        </p>

                        <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                            @auth
                                <flux:button :href="route('dashboard')" variant="primary" icon-trailing="arrow-right" class="h-11 w-full px-5 sm:w-auto" wire:navigate>
                                    {{ __('Open your workspace') }}
                                </flux:button>
                            @else
                                <flux:button :href="route('register')" variant="primary" icon-trailing="arrow-right" class="h-11 w-full px-5 sm:w-auto" wire:navigate>
                                    {{ __('Start flowing') }}
                                </flux:button>
                                <flux:button :href="route('login')" variant="outline" icon="play" class="h-11 w-full px-5 sm:w-auto" wire:navigate>
                                    {{ __('Explore the demo') }}
                                </flux:button>
                            @endauth
                        </div>

                        <div class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-3 text-xs font-medium text-zinc-400 dark:text-zinc-500">
                            <span class="inline-flex items-center gap-2">
                                <flux:icon name="check-circle" variant="micro" class="size-4 text-mint-500" />
                                {{ __('Single workspace') }}
                            </span>
                            <span class="inline-flex items-center gap-2">
                                <flux:icon name="check-circle" variant="micro" class="size-4 text-mint-500" />
                                {{ __('Role-based access') }}
                            </span>
                            <span class="inline-flex items-center gap-2">
                                <flux:icon name="check-circle" variant="micro" class="size-4 text-mint-500" />
                                {{ __('Built with Livewire') }}
                            </span>
                        </div>
                    </div>

                    <div class="relative mx-auto w-full max-w-lg">
                        <div class="absolute -inset-5 -z-10 rounded-[2.5rem] bg-gradient-to-br from-brand-400/25 via-brand-200/10 to-mint-300/25 blur-2xl"></div>

                        <div class="tf-surface relative overflow-hidden p-4 shadow-xl sm:p-5">
                            <div class="flex items-center justify-between border-b border-zinc-100 pb-3 dark:border-white/5">
                                <div class="flex items-center gap-2">
                                    <span class="size-2 rounded-full bg-red-400"></span>
                                    <span class="size-2 rounded-full bg-amber-400"></span>
                                    <span class="size-2 rounded-full bg-mint-400"></span>
                                </div>
                                <span class="tf-kbd">taskflow / board</span>
                            </div>

                            <div class="mt-4 flex items-center justify-between">
                                <div>
                                    <p class="text-[10px] font-semibold tracking-[0.14em] text-zinc-400 uppercase">{{ __('Website Redesign') }}</p>
                                    <p class="mt-1 text-sm font-semibold">{{ __('Launch board') }}</p>
                                </div>
                                <div class="flex -space-x-1.5">
                                    <span class="flex size-7 items-center justify-center rounded-full bg-brand-100 text-[10px] font-semibold text-brand-700 ring-2 ring-white dark:bg-brand-500/20 dark:text-brand-200 dark:ring-zinc-900">AM</span>
                                    <span class="flex size-7 items-center justify-center rounded-full bg-mint-100 text-[10px] font-semibold text-mint-700 ring-2 ring-white dark:bg-mint-500/20 dark:text-mint-200 dark:ring-zinc-900">JL</span>
                                    <span class="flex size-7 items-center justify-center rounded-full bg-amber-100 text-[10px] font-semibold text-amber-700 ring-2 ring-white dark:bg-amber-500/20 dark:text-amber-200 dark:ring-zinc-900">SK</span>
                                </div>
                            </div>

                            <div class="mt-4 grid grid-cols-3 gap-2">
                                <div class="rounded-2xl bg-zinc-50 p-2.5 dark:bg-white/[0.03]">
                                    <p class="flex items-center gap-1 text-[9px] font-semibold tracking-[0.1em] text-zinc-400 uppercase">
                                        <span class="size-1.5 rounded-full bg-zinc-400"></span> {{ __('To do') }}
                                    </p>
                                    <div class="mt-2 space-y-2">
                                        <div class="rounded-xl border border-zinc-200/80 bg-white p-2 shadow-xs dark:border-white/10 dark:bg-zinc-900">
                                            <div class="h-1.5 w-10 rounded-full bg-brand-300"></div>
                                            <div class="mt-1.5 h-1.5 w-16 rounded-full bg-zinc-200 dark:bg-white/10"></div>
                                            <div class="mt-2 flex items-center justify-between">
                                                <div class="h-1 w-6 rounded-full bg-zinc-200 dark:bg-white/10"></div>
                                                <span class="size-3 rounded-full bg-brand-100 dark:bg-brand-500/20"></span>
                                            </div>
                                        </div>
                                        <div class="rounded-xl border border-zinc-200/80 bg-white p-2 shadow-xs dark:border-white/10 dark:bg-zinc-900">
                                            <div class="h-1.5 w-12 rounded-full bg-amber-300"></div>
                                            <div class="mt-1.5 h-1.5 w-10 rounded-full bg-zinc-200 dark:bg-white/10"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="rounded-2xl bg-zinc-50 p-2.5 dark:bg-white/[0.03]">
                                    <p class="flex items-center gap-1 text-[9px] font-semibold tracking-[0.1em] text-zinc-400 uppercase">
                                        <span class="size-1.5 rounded-full bg-blue-400"></span> {{ __('In flow') }}
                                    </p>
                                    <div class="mt-2 space-y-2">
                                        <div class="rounded-xl border border-brand-200/80 bg-white p-2 shadow-sm dark:border-brand-500/20 dark:bg-zinc-900">
                                            <div class="h-1.5 w-14 rounded-full bg-brand-400"></div>
                                            <div class="mt-1.5 h-1.5 w-12 rounded-full bg-zinc-200 dark:bg-white/10"></div>
                                            <div class="mt-2 flex items-center justify-between">
                                                <div class="h-1 w-8 rounded-full bg-zinc-200 dark:bg-white/10"></div>
                                                <span class="size-3 rounded-full bg-mint-100 dark:bg-mint-500/20"></span>
                                            </div>
                                        </div>
                                        <div class="rounded-xl border border-zinc-200/80 bg-white p-2 shadow-xs dark:border-white/10 dark:bg-zinc-900">
                                            <div class="h-1.5 w-9 rounded-full bg-blue-300"></div>
                                            <div class="mt-1.5 h-1.5 w-14 rounded-full bg-zinc-200 dark:bg-white/10"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="rounded-2xl bg-zinc-50 p-2.5 dark:bg-white/[0.03]">
                                    <p class="flex items-center gap-1 text-[9px] font-semibold tracking-[0.1em] text-zinc-400 uppercase">
                                        <span class="size-1.5 rounded-full bg-mint-400"></span> {{ __('Done') }}
                                    </p>
                                    <div class="mt-2 space-y-2">
                                        <div class="rounded-xl border border-mint-200/70 bg-white p-2 shadow-xs dark:border-mint-500/20 dark:bg-zinc-900">
                                            <div class="flex items-center gap-1.5">
                                                <span class="flex size-3.5 items-center justify-center rounded-full bg-mint-100 dark:bg-mint-500/20">
                                                    <flux:icon name="check" variant="micro" class="size-2.5 text-mint-600 dark:text-mint-300" />
                                                </span>
                                                <div class="h-1.5 w-10 rounded-full bg-zinc-200 dark:bg-white/10"></div>
                                            </div>
                                            <div class="mt-2 h-1.5 w-14 rounded-full bg-zinc-100 dark:bg-white/5"></div>
                                        </div>
                                        <div class="rounded-xl border border-zinc-200/80 bg-white p-2 opacity-70 shadow-xs dark:border-white/10 dark:bg-zinc-900">
                                            <div class="flex items-center gap-1.5">
                                                <span class="flex size-3.5 items-center justify-center rounded-full bg-mint-100 dark:bg-mint-500/20">
                                                    <flux:icon name="check" variant="micro" class="size-2.5 text-mint-600 dark:text-mint-300" />
                                                </span>
                                                <div class="h-1.5 w-8 rounded-full bg-zinc-200 dark:bg-white/10"></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-4 rounded-2xl border border-zinc-100 bg-gradient-to-r from-brand-50/80 to-mint-50/60 p-3 dark:border-white/5 dark:from-brand-500/10 dark:to-mint-500/5">
                                <div class="flex items-center justify-between text-[10px] font-medium text-zinc-500 dark:text-zinc-400">
                                    <span>{{ __('Sprint progress') }}</span>
                                    <span class="font-semibold text-brand-700 dark:text-brand-200">68%</span>
                                </div>
                                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-white/80 dark:bg-white/10">
                                    <div class="h-full w-[68%] rounded-full bg-gradient-to-r from-brand-500 to-mint-400"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section id="features" class="mx-auto w-full max-w-7xl px-5 pb-20 sm:px-8">
                <div class="mx-auto max-w-2xl text-center">
                    <span class="tf-eyebrow">{{ __('Everything in one place') }}</span>
                    <h2 class="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('A workspace that feels effortless.') }}</h2>
                    <p class="mt-3 text-sm leading-6 text-zinc-500 dark:text-zinc-400">
                        {{ __('Purpose-built for small teams that want clarity without the clutter.') }}
                    </p>
                </div>

                <div class="mt-10 grid gap-4 md:grid-cols-3">
                    @foreach ([
                        ['icon' => 'view-columns', 'tone' => 'brand', 'title' => __('Flow boards'), 'copy' => __('Drag tasks across four calm columns and keep status updates instant.')],
                        ['icon' => 'folder', 'tone' => 'mint', 'title' => __('Project pulse'), 'copy' => __('See owners, timelines and progress without opening a single report.')],
                        ['icon' => 'chart-bar', 'tone' => 'amber', 'title' => __('Useful reports'), 'copy' => __('Completion rates, overdue work and team load — always one click away.')],
                    ] as $feature)
                        <article class="tf-surface tf-lift group p-6">
                            <span @class([
                                'flex size-12 items-center justify-center rounded-2xl ring-1',
                                'bg-brand-50 text-brand-600 ring-brand-100 dark:bg-brand-500/10 dark:text-brand-300 dark:ring-brand-500/20' => $feature['tone'] === 'brand',
                                'bg-mint-50 text-mint-600 ring-mint-100 dark:bg-mint-500/10 dark:text-mint-300 dark:ring-mint-500/20' => $feature['tone'] === 'mint',
                                'bg-amber-50 text-amber-600 ring-amber-100 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/20' => $feature['tone'] === 'amber',
                            ])>
                                <flux:icon :name="$feature['icon']" variant="outline" class="size-6" />
                            </span>

                            <h3 class="mt-5 text-base font-semibold">{{ $feature['title'] }}</h3>
                            <p class="mt-2 text-sm leading-6 text-zinc-500 dark:text-zinc-400">{{ $feature['copy'] }}</p>
                        </article>
                    @endforeach
                </div>
            </section>

            <section id="flow" class="mx-auto w-full max-w-7xl px-5 pb-20 sm:px-8">
                <div class="tf-hero relative overflow-hidden rounded-3xl px-6 py-12 text-white sm:px-10 lg:px-14 lg:py-16">
                    <div class="tf-hero-mesh pointer-events-none absolute inset-0"></div>

                    <div class="relative grid items-center gap-10 lg:grid-cols-[1fr_auto]">
                        <div class="max-w-2xl">
                            <span class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-[10px] font-semibold tracking-[0.16em] uppercase">
                                <span class="size-1.5 rounded-full bg-mint-300"></span>
                                {{ __('Three steps to flow') }}
                            </span>

                            <h2 class="mt-5 text-3xl leading-tight font-semibold tracking-tight sm:text-4xl">
                                {{ __('Plan it. Move it. See it land.') }}
                            </h2>

                            <div class="mt-8 grid gap-4 sm:grid-cols-3">
                                @foreach ([
                                    ['01', __('Capture'), __('Create a project and add the work.')],
                                    ['02', __('Flow'), __('Drag cards as work moves forward.')],
                                    ['03', __('Land'), __('Watch progress and deadlines update.')],
                                ] as [$number, $title, $copy])
                                    <div class="rounded-2xl border border-white/15 bg-white/10 p-4 backdrop-blur-sm">
                                        <span class="text-[10px] font-semibold tracking-[0.16em] text-mint-300">{{ $number }}</span>
                                        <p class="mt-2 text-sm font-semibold">{{ $title }}</p>
                                        <p class="mt-1 text-xs leading-5 text-white/65">{{ $copy }}</p>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="flex flex-col items-start gap-3 lg:items-end">
                            @guest
                                <flux:button :href="route('register')" variant="primary" icon-trailing="arrow-right" class="h-11 px-5 bg-white! text-brand-700! hover:bg-brand-50! dark:bg-white! dark:text-brand-700!" wire:navigate>
                                    {{ __('Create your workspace') }}
                                </flux:button>
                                <p class="text-xs text-white/50">{{ __('Free to explore. Built to last.') }}</p>
                            @else
                                <flux:button :href="route('dashboard')" variant="primary" icon-trailing="arrow-right" class="h-11 px-5 bg-white! text-brand-700! hover:bg-brand-50! dark:bg-white! dark:text-brand-700!" wire:navigate>
                                    {{ __('Go to dashboard') }}
                                </flux:button>
                            @endguest
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t border-zinc-200/60 bg-white/40 py-8 dark:border-white/10 dark:bg-zinc-950/40">
            <div class="mx-auto flex w-full max-w-7xl flex-col items-center justify-between gap-4 px-5 sm:flex-row sm:px-8">
                <x-app-logo href="{{ route('home') }}" wire:navigate />

                <p class="text-xs text-zinc-400 dark:text-zinc-500">
                    &copy; {{ date('Y') }} {{ config('app.name') }}. {{ __('Made for teams in motion.') }}
                </p>
            </div>
        </footer>
    </body>
</html>
