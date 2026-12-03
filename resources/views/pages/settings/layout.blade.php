<div class="flex items-start gap-6 max-md:flex-col">
    <div class="w-full md:w-56 md:shrink-0">
        <div class="tf-surface p-2">
            <flux:navlist aria-label="{{ __('Settings') }}">
                <flux:navlist.item icon="user" :href="route('profile.edit')" :current="request()->routeIs('profile.*')" wire:navigate>{{ __('Profile') }}</flux:navlist.item>
                <flux:navlist.item icon="shield-check" :href="route('security.edit')" :current="request()->routeIs('security.*')" wire:navigate>{{ __('Security') }}</flux:navlist.item>
                <flux:navlist.item icon="paint-brush" :href="route('appearance.edit')" :current="request()->routeIs('appearance.*')" wire:navigate>{{ __('Appearance') }}</flux:navlist.item>
                <flux:navlist.item icon="bell" :href="route('notifications.edit')" :current="request()->routeIs('notifications.edit')" wire:navigate>{{ __('Notifications') }}</flux:navlist.item>
                <flux:navlist.item icon="play-circle" :href="route('tutorials.edit')" :current="request()->routeIs('tutorials.edit')" wire:navigate>{{ __('Tutorials') }}</flux:navlist.item>
            </flux:navlist>
        </div>

        <div class="mt-3 hidden rounded-2xl border border-brand-100 bg-gradient-to-br from-brand-50 to-mint-50/60 p-4 md:block dark:border-brand-500/20 dark:from-brand-500/10 dark:to-mint-500/5">
            <div class="flex items-center gap-2">
                <span class="flex size-7 items-center justify-center rounded-lg bg-white/80 text-brand-600 shadow-xs dark:bg-white/10 dark:text-brand-300">
                    <flux:icon name="lock-closed" variant="micro" class="size-4" />
                </span>
                <p class="text-[11px] font-semibold text-brand-800 dark:text-brand-200">{{ __('Secure by default') }}</p>
            </div>
            <p class="mt-2 text-[11px] leading-4 text-brand-700/70 dark:text-brand-200/70">
                {{ __('Use a long, unique password and keep your sign-in methods up to date.') }}
            </p>
        </div>
    </div>

    <div class="min-w-0 flex-1 self-stretch max-md:pt-2">
        <p class="tf-eyebrow">{{ __('Settings') }}</p>
        <flux:heading size="lg" level="2" class="mt-1.5">{{ $heading ?? '' }}</flux:heading>
        <flux:subheading class="mt-1">{{ $subheading ?? '' }}</flux:subheading>

        <div class="mt-5 w-full max-w-xl">
            {{ $slot }}
        </div>
    </div>
</div>
