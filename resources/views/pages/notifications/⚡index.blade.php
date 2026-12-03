<?php

use App\Enums\NotificationCategory;
use Flux\Flux;
use Illuminate\Notifications\DatabaseNotification;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Notifications')] class extends Component
{
    use WithPagination;

    #[Url(history: true)]
    public bool $unreadOnly = false;

    #[Url(history: true)]
    public string $category = '';

    /**
     * Get the authenticated user's notifications.
     *
     * @return \Illuminate\Pagination\LengthAwarePaginator<int, DatabaseNotification>
     */
    #[Computed]
    public function notifications()
    {
        return auth()->user()
            ->notifications()
            ->when($this->unreadOnly, fn ($query) => $query->whereNull('read_at'))
            ->when($this->category !== '', fn ($query) => $query->where('data->category', $this->category))
            ->latest()
            ->paginate(15);
    }

    #[Computed]
    public function unreadCount(): int
    {
        return auth()->user()->unreadNotifications()->count();
    }

    public function markAsRead(string $notificationId): void
    {
        $notification = auth()->user()->notifications()->whereKey($notificationId)->firstOrFail();

        $notification->markAsRead();

        unset($this->notifications, $this->unreadCount);
    }

    public function markAsUnread(string $notificationId): void
    {
        $notification = auth()->user()->notifications()->whereKey($notificationId)->firstOrFail();

        $notification->markAsUnread();

        unset($this->notifications, $this->unreadCount);
    }

    public function markAllAsRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);

        unset($this->notifications, $this->unreadCount);

        Flux::toast(variant: 'success', text: __('All notifications marked as read.'));
    }

    public function clearFilters(): void
    {
        $this->reset('unreadOnly', 'category');
        $this->resetPage();
    }
}; ?>

<div class="mx-auto w-full max-w-4xl space-y-6">
    <x-page-header :title="__('Notifications')" :description="__('Comments, assignments, deadlines and status changes that need your attention.')">
        <x-slot:actions>
            @if ($this->unreadCount > 0)
                <flux:button variant="primary" icon="check-circle" wire:click="markAllAsRead">
                    {{ __('Mark all as read') }}
                </flux:button>
            @endif
            <x-help-link help-key="notifications" />
        </x-slot:actions>
    </x-page-header>

    <div class="tf-filter-bar">
        <flux:checkbox wire:model.live="unreadOnly" :label="__('Unread only')" />

        <flux:select wire:model.live="category" class="lg:w-56">
            <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
            @foreach (NotificationCategory::cases() as $notificationCategory)
                <flux:select.option :value="$notificationCategory->value">{{ $notificationCategory->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        @if ($unreadOnly || $category !== '')
            <flux:button wire:click="clearFilters" variant="ghost" size="sm" icon="x-mark">
                {{ __('Clear filters') }}
            </flux:button>
        @endif

        <span class="text-xs font-medium text-zinc-400 lg:ms-auto dark:text-zinc-500">
            {{ trans_choice(':count unread|:count unread', $this->unreadCount) }}
        </span>
    </div>

    @if ($this->notifications->isEmpty())
        <div class="tf-panel p-5">
            <x-empty-state
                icon="bell"
                :heading="__('No notifications')"
                :description="$unreadOnly || $category !== ''
                    ? __('Try adjusting your filters.')
                    : __('You are all caught up. New activity will appear here.')"
            />
        </div>
    @else
        <div class="tf-panel divide-y divide-zinc-100 dark:divide-white/5">
            @foreach ($this->notifications as $notification)
                @php
                    $data = $notification->data;
                    $notificationCategory = NotificationCategory::tryFrom($data['category'] ?? '');
                    $isUnread = $notification->read_at === null;
                @endphp

                <article wire:key="notification-{{ $notification->id }}" @class([
                    'relative flex gap-3 p-4 transition sm:p-5',
                    'bg-brand-50/40 dark:bg-brand-500/5' => $isUnread,
                ])>
                    <span @class([
                        'flex size-10 shrink-0 items-center justify-center rounded-2xl',
                        'bg-brand-100 text-brand-700 dark:bg-brand-500/15 dark:text-brand-300' => $isUnread,
                        'bg-zinc-100 text-zinc-500 dark:bg-white/5 dark:text-zinc-400' => ! $isUnread,
                    ])>
                        <flux:icon :name="$data['icon'] ?? $notificationCategory?->icon() ?? 'bell'" variant="micro" class="size-5" />
                    </span>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="flex items-center gap-2 text-sm font-semibold text-zinc-900 dark:text-white">
                                    @if ($isUnread)
                                        <span class="size-1.5 shrink-0 rounded-full bg-brand-500"></span>
                                    @endif
                                    {{ $data['title'] ?? __('Notification') }}
                                </p>

                                <p class="mt-1 text-sm leading-6 text-zinc-500 dark:text-zinc-400">
                                    {{ $data['body'] ?? '' }}
                                </p>

                                @if (! empty($data['comment']))
                                    <p class="mt-2 rounded-xl border-s-2 border-brand-300 bg-zinc-50 px-3 py-2 text-sm text-zinc-600 dark:border-brand-500/50 dark:bg-white/5 dark:text-zinc-300">
                                        {{ $data['comment'] }}
                                    </p>
                                @endif

                                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-400 dark:text-zinc-500">
                                    @if ($notificationCategory)
                                        <span class="inline-flex items-center gap-1">
                                            <flux:icon :name="$notificationCategory->icon()" variant="micro" class="size-3.5" />
                                            {{ $notificationCategory->label() }}
                                        </span>
                                    @endif

                                    @if (! empty($data['business_name']))
                                        <span>{{ $data['business_name'] }}</span>
                                    @endif

                                    <span>{{ $notification->created_at->diffForHumans() }}</span>
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center gap-1">
                                @if (! empty($data['url']))
                                    <flux:button :href="$data['url']" variant="primary" size="xs" icon="arrow-up-right" wire:navigate>
                                        {{ __('Open') }}
                                    </flux:button>
                                @endif

                                @if ($isUnread)
                                    <flux:button variant="ghost" size="xs" icon="check" wire:click="markAsRead('{{ $notification->id }}')">
                                        {{ __('Read') }}
                                    </flux:button>
                                @else
                                    <flux:button variant="ghost" size="xs" icon="arrow-uturn-left" wire:click="markAsUnread('{{ $notification->id }}')">
                                        {{ __('Unread') }}
                                    </flux:button>
                                @endif
                            </div>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="tf-panel-footer">
            {{ $this->notifications->links() }}
        </div>
    @endif
</div>
