@props(['showTeam' => true])

<flux:dropdown position="bottom" align="start">
    <button
        type="button"
        class="group flex w-full items-center gap-2 rounded-xl border border-transparent p-1.5 transition hover:border-zinc-200 hover:bg-white/80 dark:hover:border-white/10 dark:hover:bg-white/5"
        data-test="sidebar-menu-button"
    >
        <span class="relative">
            <flux:avatar :initials="auth()->user()->initials()" size="sm" class="ring-2 ring-white dark:ring-zinc-900" />
            <span class="absolute -right-0.5 -bottom-0.5 size-2.5 rounded-full bg-mint-400 ring-2 ring-white dark:ring-zinc-950"></span>
        </span>

        <div class="in-data-flux-sidebar-collapsed-desktop:hidden mx-1 grid flex-1 text-start text-sm leading-tight">
            <span class="truncate font-semibold text-zinc-700 group-hover:text-zinc-900 dark:text-zinc-200 dark:group-hover:text-white">{{ auth()->user()->name }}</span>
            @if($showTeam && auth()->user()->currentTeam)
                <span class="truncate text-xs text-zinc-400 dark:text-zinc-500">{{ auth()->user()->currentTeam->name }}</span>
            @else
                <span class="truncate text-[10px] font-medium tracking-[0.12em] text-zinc-400 uppercase dark:text-zinc-500">{{ auth()->user()->role->label() }}</span>
            @endif
        </div>
        <flux:icon name="chevrons-up-down" variant="micro" class="in-data-flux-sidebar-collapsed-desktop:hidden ms-auto size-4 text-zinc-400 transition group-hover:text-brand-500" />
    </button>

    <flux:menu>
        <div class="flex items-center gap-3 rounded-xl bg-brand-50/60 px-2 py-2 text-start text-sm dark:bg-brand-500/10">
            <flux:avatar
                :name="auth()->user()->name"
                :initials="auth()->user()->initials()"
                class="ring-2 ring-white dark:ring-zinc-900"
            />
            <div class="grid flex-1 text-start text-sm leading-tight">
                <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
            </div>
        </div>
        <flux:menu.separator />
        <flux:menu.radio.group>
            <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                {{ __('Settings') }}
            </flux:menu.item>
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
        </flux:menu.radio.group>
    </flux:menu>
</flux:dropdown>
