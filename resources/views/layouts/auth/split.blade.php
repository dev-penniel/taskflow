<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="tf-app-bg min-h-screen text-zinc-900 antialiased dark:text-zinc-100">
        <div class="grid min-h-dvh lg:grid-cols-[1.02fr_1fr]">
            <aside class="tf-hero relative hidden overflow-hidden p-10 text-white lg:flex xl:p-14">
                <div class="tf-hero-mesh pointer-events-none absolute inset-0"></div>
                <div class="pointer-events-none absolute -top-24 -left-24 size-80 rounded-full bg-mint-400/20 blur-3xl"></div>
                <div class="pointer-events-none absolute right-0 bottom-0 size-96 rounded-full bg-brand-300/20 blur-3xl"></div>

                <div class="relative flex w-full flex-col">
                    <x-app-logo :inverted="true" href="{{ route('home') }}" wire:navigate />

                    <div class="my-auto max-w-lg py-14">
                        <span class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-[10px] font-semibold tracking-[0.16em] uppercase backdrop-blur-sm">
                            <span class="size-1.5 rounded-full bg-mint-300"></span>
                            {{ __('Built for focused teams') }}
                        </span>

                        <h2 class="mt-6 text-4xl leading-[1.08] font-semibold tracking-tight xl:text-5xl">
                            {{ __('Work flows better when everyone can see it.') }}
                        </h2>

                        <p class="mt-5 max-w-md text-sm leading-6 text-white/70">
                            {{ __('TaskFlow brings projects, tasks and deadlines into one calm, beautifully organised workspace.') }}
                        </p>

                        <ul class="mt-8 grid gap-3 text-sm">
                            @foreach ([
                                __('Drag-and-drop task board'),
                                __('Clear project progress at a glance'),
                                __('Deadlines that never slip through'),
                            ] as $feature)
                                <li class="flex items-center gap-3">
                                    <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-white/12 ring-1 ring-white/20">
                                        <flux:icon name="check" variant="micro" class="size-3.5 text-mint-300" />
                                    </span>
                                    <span class="text-white/85">{{ $feature }}</span>
                                </li>
                            @endforeach
                        </ul>

                        <div class="mt-10 grid grid-cols-3 gap-2.5">
                            <div class="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                                <p class="text-[9px] font-semibold tracking-[0.14em] text-white/50 uppercase">{{ __('To do') }}</p>
                                <div class="mt-2 h-1.5 w-10 rounded-full bg-white/25"></div>
                                <div class="mt-1.5 h-1.5 w-14 rounded-full bg-white/15"></div>
                            </div>
                            <div class="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                                <p class="text-[9px] font-semibold tracking-[0.14em] text-mint-200/70 uppercase">{{ __('In flow') }}</p>
                                <div class="mt-2 h-1.5 w-12 rounded-full bg-mint-300/70"></div>
                                <div class="mt-1.5 h-1.5 w-8 rounded-full bg-white/15"></div>
                            </div>
                            <div class="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                                <p class="text-[9px] font-semibold tracking-[0.14em] text-white/50 uppercase">{{ __('Done') }}</p>
                                <div class="mt-2 flex items-center gap-1.5">
                                    <span class="flex size-4 items-center justify-center rounded-full bg-mint-400/20">
                                        <flux:icon name="check" variant="micro" class="size-2.5 text-mint-300" />
                                    </span>
                                    <div class="h-1.5 w-10 rounded-full bg-white/20"></div>
                                </div>
                                <div class="mt-1.5 h-1.5 w-7 rounded-full bg-white/10"></div>
                            </div>
                        </div>
                    </div>

                    <p class="text-xs text-white/40">
                        &copy; {{ date('Y') }} {{ config('app.name') }}. {{ __('A calmer way to get things done.') }}
                    </p>
                </div>
            </aside>

            <main class="flex min-h-dvh items-center justify-center px-5 py-10 sm:px-8 lg:px-12">
                <div class="w-full max-w-md">
                    <div class="mb-8 flex justify-center lg:hidden">
                        <x-app-logo href="{{ route('home') }}" wire:navigate />
                    </div>

                    <div class="rounded-3xl border border-white/70 bg-white/85 p-6 shadow-lg backdrop-blur-xl sm:p-8 dark:border-white/10 dark:bg-zinc-900/80">
                        <div class="flex flex-col gap-6">
                            {{ $slot }}
                        </div>
                    </div>

                    <p class="mt-6 text-center text-[11px] text-zinc-400 dark:text-zinc-500">
                        {{ __('Simple by design. Secure by default.') }}
                    </p>
                </div>
            </main>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
