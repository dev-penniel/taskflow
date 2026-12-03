<?php

use App\Enums\NotificationCategory;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Notification Preferences')] class extends Component
{
    /** @var array<string, bool> */
    public array $preferences = [];

    public function mount(): void
    {
        $this->preferences = auth()->user()->notificationPreferences();
    }

    public function save(): void
    {
        $rules = [];

        foreach (NotificationCategory::cases() as $category) {
            $rules['preferences.'.$category->preferenceKey()] = ['boolean'];
        }

        $validated = $this->validate($rules);

        auth()->user()->update([
            'notification_preferences' => $validated['preferences'] ?? [],
        ]);

        Flux::toast(variant: 'success', text: __('Notification preferences saved.'));
    }
}; ?>

<div>
    <x-page-header :title="__('Notifications')" :description="__('Choose which updates reach your inbox by email. In-app notifications are always available.')">
        <x-slot:actions>
            <flux:button :href="route('notifications.index')" variant="ghost" icon="bell" wire:navigate>
                {{ __('Notification Centre') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <form wire:submit="save" class="tf-form-card">
        <div class="flex items-center gap-3">
            <span class="tf-icon-tile-brand">
                <flux:icon name="envelope" variant="micro" class="size-5" />
            </span>
            <div>
                <p class="tf-eyebrow">{{ __('Email notifications') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Turn each category on or off. You can change this at any time.') }}</p>
            </div>
        </div>

        <div class="divide-y divide-zinc-100 dark:divide-white/5">
            @foreach (NotificationCategory::cases() as $category)
                <div class="flex items-start justify-between gap-4 py-4">
                    <div class="flex items-start gap-3">
                        <span class="tf-icon-tile size-9 shrink-0">
                            <flux:icon :name="$category->icon()" variant="micro" class="size-4.5" />
                        </span>
                        <div>
                            <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $category->label() }}</p>
                            <p class="mt-0.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $category->description() }}</p>
                        </div>
                    </div>

                    <flux:switch
                        wire:model="preferences.{{ $category->preferenceKey() }}"
                        :label="__('Email me')"
                    />
                </div>
            @endforeach
        </div>

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        <div class="flex items-center justify-end gap-2">
            <flux:button type="submit" variant="primary" icon="check">
                {{ __('Save Preferences') }}
            </flux:button>
        </div>
    </form>
</div>
