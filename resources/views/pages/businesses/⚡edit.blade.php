<?php

use App\Enums\BusinessRole;
use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Manage Business')] class extends Component
{
    public Business $business;

    public string $name = '';

    public string $description = '';

    public string $status = 'active';

    public string $member_id = '';

    public string $member_role = 'member';

    public function mount(Business $business): void
    {
        Gate::authorize('update', $business);

        $this->business = $business;
        $this->name = $business->name;
        $this->description = $business->description ?? '';
        $this->status = $business->status->value;
    }

    /**
     * Get the business members.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function members()
    {
        return $this->business->members()
            ->orderBy('name')
            ->get();
    }

    /**
     * Get active users who are not yet members.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function availableUsers()
    {
        return User::query()
            ->where('is_active', true)
            ->whereNotIn('id', $this->members->pluck('id'))
            ->orderBy('name')
            ->get();
    }

    public function save(): void
    {
        Gate::authorize('update', $this->business);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'string', 'in:active,inactive'],
        ]);

        $this->business->update($validated);

        if ($validated['status'] === BusinessStatus::Inactive->value && ! auth()->user()->isAdmin()) {
            session()->forget('current_business_id');

            Flux::toast(variant: 'success', text: __('Business updated and deactivated.'));

            $this->redirectRoute('businesses.index', navigate: true);

            return;
        }

        Flux::toast(variant: 'success', text: __('Business updated.'));
    }

    public function addMember(): void
    {
        Gate::authorize('manageMembers', $this->business);

        $validated = $this->validate([
            'member_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where('is_active', true),
                Rule::notIn($this->business->members()->pluck('users.id')->all()),
            ],
            'member_role' => ['required', Rule::enum(BusinessRole::class)],
        ]);

        $this->business->members()->attach($validated['member_id'], [
            'role' => $validated['member_role'],
            'is_active' => true,
        ]);

        $this->reset('member_id', 'member_role');
        $this->member_role = BusinessRole::Member->value;

        unset($this->members, $this->availableUsers);

        Flux::toast(variant: 'success', text: __('Member added.'));
    }

    public function updateMemberRole(int $userId, string $role): void
    {
        Gate::authorize('manageMembers', $this->business);

        $validated = validator(
            ['role' => $role],
            ['role' => ['required', Rule::enum(BusinessRole::class)]],
        )->validate();

        if ($validated['role'] !== BusinessRole::BusinessAdmin->value && $this->isLastActiveAdmin($userId)) {
            Flux::toast(variant: 'danger', text: __('A business needs at least one active administrator.'));

            return;
        }

        $this->business->members()->updateExistingPivot($userId, ['role' => $validated['role']]);

        unset($this->members);

        Flux::toast(variant: 'success', text: __('Member role updated.'));
    }

    public function toggleMember(int $userId): void
    {
        Gate::authorize('manageMembers', $this->business);

        $member = $this->business->members()->whereKey($userId)->firstOrFail();

        if ($member->pivot->is_active && $this->isLastActiveAdmin($userId)) {
            Flux::toast(variant: 'danger', text: __('A business needs at least one active administrator.'));

            return;
        }

        $this->business->members()->updateExistingPivot($userId, [
            'is_active' => ! $member->pivot->is_active,
        ]);

        unset($this->members);

        Flux::toast(variant: 'success', text: __('Member access updated.'));
    }

    public function removeMember(int $userId): void
    {
        Gate::authorize('manageMembers', $this->business);

        if ($this->isLastActiveAdmin($userId)) {
            Flux::toast(variant: 'danger', text: __('A business needs at least one active administrator.'));

            return;
        }

        $this->business->members()->detach($userId);

        unset($this->members, $this->availableUsers);

        Flux::toast(variant: 'success', text: __('Member removed.'));
    }

    public function deleteBusiness(): void
    {
        Gate::authorize('delete', $this->business);

        $name = $this->business->name;

        $this->business->delete();

        if (session('current_business_id') === $this->business->id) {
            session()->forget('current_business_id');
        }

        $this->dispatch('close-modal', name: 'confirm-business-deletion');

        Flux::toast(variant: 'success', text: __('Business ":name" deleted.', ['name' => $name]));

        $this->redirectRoute('businesses.index', navigate: true);
    }

    /**
     * Determine whether the member is the only active business administrator.
     */
    protected function isLastActiveAdmin(int $userId): bool
    {
        $member = $this->business->members()->whereKey($userId)->first();

        if ($member?->pivot?->role !== BusinessRole::BusinessAdmin->value || ! $member->pivot->is_active) {
            return false;
        }

        return $this->business->members()
            ->wherePivot('role', BusinessRole::BusinessAdmin->value)
            ->wherePivot('is_active', true)
            ->count() <= 1;
    }
}; ?>

<div class="mx-auto w-full max-w-4xl space-y-6">
    <x-page-header
        :title="__('Manage Business')"
        :description="__('Update :name, manage members and control access.', ['name' => $business->name])"
    >
        <x-slot:actions>
            <flux:button :href="route('businesses.index')" variant="ghost" icon="arrow-left" wire:navigate>
                {{ __('Back to Businesses') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <form wire:submit="save" class="tf-form-card">
        <div class="flex items-center gap-3">
            <span class="tf-icon-tile-brand">
                <flux:icon name="building-office" variant="micro" class="size-5" />
            </span>
            <div>
                <p class="tf-eyebrow">{{ __('Business details') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Keep the organisation profile and status up to date.') }}</p>
            </div>
        </div>

        <flux:input wire:model="name" :label="__('Business Name')" type="text" required />

        <flux:textarea wire:model="description" :label="__('Description')" rows="4" />

        <flux:select wire:model="status" :label="__('Status')" required>
            @foreach (BusinessStatus::cases() as $businessStatus)
                <flux:select.option :value="$businessStatus->value">{{ $businessStatus->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        <div class="flex items-center justify-end gap-2">
            <flux:button :href="route('businesses.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>

            <flux:button type="submit" variant="primary" data-test="update-business-button">
                {{ __('Save Changes') }}
            </flux:button>
        </div>
    </form>

    <section class="tf-panel">
        <div class="tf-panel-header">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile-mint size-9">
                    <flux:icon name="users" variant="micro" class="size-4.5" />
                </span>
                <div>
                    <flux:heading size="sm" level="2">{{ __('Members') }}</flux:heading>
                    <flux:text class="text-sm">{{ trans_choice(':count member|:count members', $this->members->count()) }}</flux:text>
                </div>
            </div>
        </div>

        <div class="tf-panel-body space-y-5">
            @can('manageMembers', $business)
                <form wire:submit="addMember" class="grid gap-3 rounded-2xl border border-dashed border-brand-200 bg-brand-50/40 p-4 sm:grid-cols-[1fr_auto_auto] dark:border-brand-500/20 dark:bg-brand-500/5">
                    <flux:select wire:model="member_id" :label="__('User')" required>
                        <flux:select.option value="">{{ __('Select a user') }}</flux:select.option>
                        @foreach ($this->availableUsers as $user)
                            <flux:select.option :value="$user->id">{{ $user->name }} ({{ $user->email }})</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:select wire:model="member_role" :label="__('Role')" required>
                        @foreach (BusinessRole::cases() as $role)
                            <flux:select.option :value="$role->value">{{ $role->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <div class="flex items-end">
                        <flux:button type="submit" variant="primary" icon="user-plus">
                            {{ __('Add') }}
                        </flux:button>
                    </div>
                </form>
            @endcan

            <div class="overflow-x-auto">
                <table class="tf-table min-w-[640px]">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Member') }}</th>
                            <th scope="col">{{ __('Role') }}</th>
                            <th scope="col">{{ __('Access') }}</th>
                            <th scope="col" class="text-end">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->members as $member)
                            <tr wire:key="business-member-{{ $member->id }}">
                                <td>
                                    <div class="flex items-center gap-3">
                                        <flux:avatar :initials="$member->initials()" size="sm" />
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-zinc-900 dark:text-white">{{ $member->name }}</p>
                                            <p class="truncate text-xs text-zinc-400 dark:text-zinc-500">{{ $member->email }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    @can('manageMembers', $business)
                                        <flux:select
                                            :value="$member->pivot->role"
                                            wire:change="updateMemberRole({{ $member->id }}, $event.target.value)"
                                            class="max-w-44"
                                        >
                                            @foreach (BusinessRole::cases() as $role)
                                                <flux:select.option :value="$role->value">{{ $role->label() }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    @else
                                        <flux:badge color="zinc" size="sm">{{ BusinessRole::tryFrom($member->pivot->role)?->label() }}</flux:badge>
                                    @endcan
                                </td>
                                <td>
                                    <flux:badge :color="$member->pivot->is_active ? 'green' : 'zinc'" size="sm">
                                        {{ $member->pivot->is_active ? __('Active') : __('Inactive') }}
                                    </flux:badge>
                                </td>
                                <td class="text-end">
                                    @can('manageMembers', $business)
                                        <div class="flex items-center justify-end gap-1">
                                            <flux:button
                                                variant="ghost"
                                                size="xs"
                                                :icon="$member->pivot->is_active ? 'pause' : 'play'"
                                                wire:click="toggleMember({{ $member->id }})"
                                            >
                                                {{ $member->pivot->is_active ? __('Pause') : __('Activate') }}
                                            </flux:button>

                                            <flux:button
                                                variant="ghost"
                                                size="xs"
                                                icon="trash"
                                                class="text-red-600! dark:text-red-400!"
                                                wire:click="removeMember({{ $member->id }})"
                                                wire:confirm="{{ __('Remove :name from this business?', ['name' => $member->name]) }}"
                                            >
                                                {{ __('Remove') }}
                                            </flux:button>
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    @can('delete', $business)
        <section class="tf-danger-zone">
            <div class="flex items-start gap-3">
                <span class="tf-icon-tile-red">
                    <flux:icon name="exclamation-triangle" variant="micro" class="size-5" />
                </span>
                <div>
                    <flux:heading size="lg" level="2">{{ __('Danger Zone') }}</flux:heading>
                    <flux:text class="mt-1">
                        {{ __('Deleting this business also deletes its projects, boards and tasks. This action cannot be undone.') }}
                    </flux:text>
                </div>
            </div>

            <div class="mt-4">
                <flux:modal.trigger name="confirm-business-deletion">
                    <flux:button variant="danger" icon="trash">
                        {{ __('Delete Business') }}
                    </flux:button>
                </flux:modal.trigger>
            </div>
        </section>

        <flux:modal name="confirm-business-deletion" focusable class="max-w-lg">
            <form wire:submit="deleteBusiness" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Delete business') }}</flux:heading>
                    <flux:subheading>
                        {{ __('Are you sure you want to delete :name and all of its projects, boards and tasks? This action cannot be undone.', ['name' => $business->name]) }}
                    </flux:subheading>
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>

                    <flux:button variant="danger" type="submit">
                        {{ __('Delete Business') }}
                    </flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</div>
