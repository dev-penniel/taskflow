<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Users')] class extends Component
{
    use WithPagination;

    #[Url(history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $role = '';

    #[Url(history: true)]
    public string $status = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    /**
     * Get the filtered list of users.
     *
     * @return \Illuminate\Pagination\LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users()
    {
        return User::query()
            ->withCount('assignedTasks')
            ->when($this->search !== '', function ($query) {
                $query->where(function ($query) {
                    $query->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('email', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->role !== '', fn ($query) => $query->where('role', $this->role))
            ->when($this->status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($this->status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(10);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRole(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'role', 'status');
        $this->resetPage();
    }
}; ?>

<div class="space-y-6">
    <x-page-header :title="__('Users')" :description="__('Manage the people who can access TaskFlow.')">
        <x-slot:actions>
            @can('create', \App\Models\User::class)
                <flux:button :href="route('users.create')" variant="primary" icon="plus" wire:navigate>
                    {{ __('New User') }}
                </flux:button>
            @endcan
            <x-help-link help-key="users" />
        </x-slot:actions>
    </x-page-header>

    <div class="tf-filter-bar">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            :placeholder="__('Search by name or email...')"
            class="lg:max-w-sm"
            clearable
        />

        <flux:select wire:model.live="role" class="lg:w-48" :placeholder="__('All roles')">
            <flux:select.option value="">{{ __('All roles') }}</flux:select.option>
            @foreach (UserRole::cases() as $userRole)
                <flux:select.option :value="$userRole->value">{{ $userRole->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="status" class="lg:w-48">
            <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
            <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
            <flux:select.option value="inactive">{{ __('Inactive') }}</flux:select.option>
        </flux:select>

        @if ($search !== '' || $role !== '' || $status !== '')
            <flux:button wire:click="clearFilters" variant="ghost" size="sm" icon="x-mark">
                {{ __('Clear filters') }}
            </flux:button>
        @endif

        <span class="text-xs font-medium text-zinc-400 lg:ms-auto dark:text-zinc-500">
            {{ trans_choice(':count member|:count members', $this->users->total()) }}
        </span>
    </div>

    <div class="tf-panel" data-tutorial="users-table">
        <div class="tf-panel-header">
            <div>
                <p class="tf-eyebrow">{{ __('Directory') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Everyone with access to this workspace.') }}</p>
            </div>

            <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-3 py-1 text-[11px] font-semibold text-brand-700 ring-1 ring-brand-100 ring-inset dark:bg-brand-500/10 dark:text-brand-200 dark:ring-brand-500/20">
                <flux:icon name="users" variant="micro" class="size-3.5" />
                {{ trans_choice(':count member|:count members', $this->users->total()) }}
            </span>
        </div>

        @if ($this->users->isEmpty())
            <div class="p-5">
                <x-empty-state
                    icon="users"
                    :heading="__('No users found')"
                    :description="$search !== '' || $role !== '' || $status !== ''
                        ? __('Try adjusting your search or filters.')
                        : __('Create the first user account to get started.')"
                />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="tf-table min-w-[720px]">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('User') }}</th>
                            <th scope="col">{{ __('Role') }}</th>
                            <th scope="col">{{ __('Status') }}</th>
                            <th scope="col">{{ __('Assigned Tasks') }}</th>
                            <th scope="col" class="text-end">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->users as $user)
                            <tr wire:key="user-{{ $user->id }}">
                                <td>
                                    <div class="flex items-center gap-3">
                                        <span class="relative">
                                            <flux:avatar :initials="$user->initials()" size="sm" class="ring-2 ring-white dark:ring-zinc-900" />
                                            <span @class([
                                                'absolute -right-0.5 -bottom-0.5 size-2.5 rounded-full ring-2 ring-white dark:ring-zinc-900',
                                                'bg-mint-400' => $user->is_active,
                                                'bg-zinc-300 dark:bg-zinc-600' => ! $user->is_active,
                                            ])></span>
                                        </span>

                                        <div class="min-w-0">
                                            <div class="flex items-center gap-2">
                                                <span class="truncate font-semibold text-zinc-900 dark:text-white">{{ $user->name }}</span>
                                                @if ($user->is(auth()->user()))
                                                    <span class="rounded-full bg-brand-50 px-2 py-0.5 text-[10px] font-semibold text-brand-600 ring-1 ring-brand-100 ring-inset dark:bg-brand-500/10 dark:text-brand-300 dark:ring-brand-500/20">{{ __('You') }}</span>
                                                @endif
                                            </div>
                                            <flux:text class="truncate text-sm">{{ $user->email }}</flux:text>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <flux:badge :color="$user->role->color()" size="sm">{{ $user->role->label() }}</flux:badge>
                                </td>
                                <td>
                                    <span @class([
                                        'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold ring-1 ring-inset',
                                        'bg-mint-50 text-mint-700 ring-mint-200/70 dark:bg-mint-500/10 dark:text-mint-300 dark:ring-mint-500/20' => $user->is_active,
                                        'bg-zinc-100 text-zinc-500 ring-zinc-200/70 dark:bg-white/5 dark:text-zinc-400 dark:ring-white/10' => ! $user->is_active,
                                    ])>
                                        <span @class([
                                            'size-1.5 rounded-full',
                                            'bg-mint-500' => $user->is_active,
                                            'bg-zinc-400' => ! $user->is_active,
                                        ])></span>
                                        {{ $user->is_active ? __('Active') : __('Inactive') }}
                                    </span>
                                </td>
                                <td>
                                    <span class="inline-flex items-center gap-1.5 text-zinc-600 dark:text-zinc-300">
                                        <flux:icon name="clipboard-document-list" variant="micro" class="size-4 text-zinc-400" />
                                        {{ $user->assigned_tasks_count }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    @can('update', $user)
                                        <flux:button :href="route('users.edit', $user)" variant="ghost" size="sm" icon="pencil" wire:navigate>
                                            {{ __('Edit') }}
                                        </flux:button>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="tf-panel-footer">
                {{ $this->users->links() }}
            </div>
        @endif
    </div>
</div>
