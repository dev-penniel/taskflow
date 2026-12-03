<?php

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Edit User')] class extends Component
{
    use PasswordValidationRules, ProfileValidationRules;

    public User $userModel;

    public string $name = '';

    public string $email = '';

    public string $role = 'user';

    public bool $is_active = true;

    /** @var array<int, string> */
    public array $permissions = [];

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(User $user): void
    {
        Gate::authorize('update', $user);

        $this->userModel = $user;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->role->value;
        $this->is_active = $user->is_active;
        $this->permissions = $user->grantedPermissions();
    }

    public function save(): void
    {
        Gate::authorize('update', $this->userModel);

        if (! $this->validateRoleAndStatusChanges()) {
            return;
        }

        $canAssignPermissions = auth()->user()->can('assignPermissions', User::class);

        $rules = [
            ...$this->profileRules($this->userModel->id),
            'role' => [
                'required',
                Rule::enum(UserRole::class),
                function (string $attribute, mixed $value, $fail): void {
                    if ($value === UserRole::Admin->value && ! auth()->user()->isAdmin()) {
                        $fail(__('Only administrators can assign the administrator role.'));
                    }
                },
            ],
            'is_active' => ['boolean'],
        ];

        if ($canAssignPermissions) {
            $rules['permissions'] = ['array'];
            $rules['permissions.*'] = ['string', Rule::in(Permission::values())];
        }

        if ($this->password !== '') {
            $rules['password'] = $this->passwordRules();
        }

        $validated = $this->validate($rules);

        DB::transaction(function () use ($validated, $canAssignPermissions): void {
            $user = User::whereKey($this->userModel->id)->lockForUpdate()->firstOrFail();

            $user->fill([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'role' => $validated['role'],
                'is_active' => $validated['is_active'],
                'permissions' => $canAssignPermissions
                    ? array_values(array_unique($validated['permissions'] ?? []))
                    : $user->grantedPermissions(),
            ]);

            if ($this->password !== '') {
                $user->password = $validated['password'];
            }

            $user->email_verified_at = now();
            $user->save();

            $this->userModel = $user;
        });

        $this->reset('password', 'password_confirmation');

        Flux::toast(variant: 'success', text: __('User updated.'));
    }

    public function deleteUser(): void
    {
        Gate::authorize('delete', $this->userModel);

        if ($this->userModel->ownedProjects()->exists()) {
            $this->dispatch('close-modal', name: 'confirm-user-deletion');

            Flux::toast(
                variant: 'danger',
                text: __('This user owns projects. Reassign those projects before deleting the account.'),
            );

            return;
        }

        $name = $this->userModel->name;

        $this->userModel->delete();

        $this->dispatch('close-modal', name: 'confirm-user-deletion');

        Flux::toast(variant: 'success', text: __('User ":name" deleted.', ['name' => $name]));

        $this->redirectRoute('users.index', navigate: true);
    }

    private function validateRoleAndStatusChanges(): bool
    {
        if (! $this->userModel->is(auth()->user())) {
            return true;
        }

        if ($this->role !== $this->userModel->role->value) {
            $this->addError('role', __('You cannot change your own role.'));

            return false;
        }

        if (! $this->is_active) {
            $this->addError('is_active', __('You cannot deactivate your own account.'));

            return false;
        }

        return true;
    }
}; ?>

<div class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header
        :title="__('Edit User')"
        :description="__('Update the account details, role and access for :name.', ['name' => $userModel->name])"
    >
        <x-slot:actions>
            <flux:button :href="route('users.index')" variant="ghost" wire:navigate>
                {{ __('Back to Users') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <form wire:submit="save" class="tf-form-card">
        <div class="flex items-center gap-3">
            <span class="tf-icon-tile-brand">
                <flux:icon name="user" variant="micro" class="size-5" />
            </span>
            <div>
                <p class="tf-eyebrow">{{ __('Account details') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Update the profile, role and access for this teammate.') }}</p>
            </div>
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autocomplete="name" />

            <flux:input wire:model="email" :label="__('Email Address')" type="email" required autocomplete="email" />

            <flux:select wire:model="role" :label="__('Role')" required :disabled="$userModel->is(auth()->user())" :description="$userModel->is(auth()->user()) ? __('You cannot change your own role.') : null">
                @foreach (UserRole::cases() as $userRole)
                    @if ($userRole !== UserRole::Admin || auth()->user()->isAdmin())
                        <flux:select.option :value="$userRole->value">{{ $userRole->label() }}</flux:select.option>
                    @endif
                @endforeach
            </flux:select>

            <div class="flex items-end pb-1">
                <flux:switch wire:model="is_active" :label="__('Account is active')" :disabled="$userModel->is(auth()->user())" :description="$userModel->is(auth()->user()) ? __('You cannot deactivate your own account.') : __('Inactive users cannot sign in.')" />
            </div>

            <flux:input wire:model="password" :label="__('New Password')" type="password" autocomplete="new-password" :description="__('Leave blank to keep the current password.')" />

            <flux:input wire:model="password_confirmation" :label="__('Confirm New Password')" type="password" autocomplete="new-password" />
        </div>

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        @php($grantedPermissions = $userModel->grantedPermissions())

        @if (auth()->user()->can('assignPermissions', User::class))
            <div>
                <p class="tf-eyebrow">{{ __('Granular permissions') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('Global and workspace roles already grant access. Add explicit permissions only when this person needs an extra capability.') }}
                </p>

                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach (Permission::cases() as $permission)
                        <label class="flex items-start gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/60 p-3 text-sm dark:border-white/10 dark:bg-white/[0.03]">
                            <input
                                type="checkbox"
                                wire:model="permissions"
                                value="{{ $permission->value }}"
                                class="mt-0.5 size-4 rounded border-zinc-300 text-brand-600 focus:ring-brand-500 dark:border-white/20 dark:bg-white/10"
                            >
                            <span>
                                <span class="block font-semibold text-zinc-900 dark:text-white">{{ $permission->label() }}</span>
                                <span class="mt-0.5 block text-xs leading-5 text-zinc-500 dark:text-zinc-400">{{ $permission->description() }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>
        @else
            <div>
                <p class="tf-eyebrow">{{ __('Granular permissions') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('Only administrators can change granular permissions.') }}
                </p>

                @if (count($grantedPermissions) > 0)
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach (Permission::cases() as $permission)
                            @if (in_array($permission->value, $grantedPermissions, true))
                                <flux:badge size="sm">{{ $permission->label() }}</flux:badge>
                            @endif
                        @endforeach
                    </div>
                @else
                    <p class="mt-3 text-sm text-zinc-400 dark:text-zinc-500">{{ __('No extra permissions assigned.') }}</p>
                @endif
            </div>
        @endif

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        <div class="flex items-center justify-end gap-2">
            <flux:button :href="route('users.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>

            <flux:button type="submit" variant="primary" data-test="update-user-button">
                {{ __('Save Changes') }}
            </flux:button>
        </div>
    </form>

    @if (! $userModel->is(auth()->user()))
        @can('delete', $userModel)
            <section class="tf-danger-zone">
                <div class="flex items-start gap-3">
                    <span class="tf-icon-tile-red">
                        <flux:icon name="exclamation-triangle" variant="micro" class="size-5" />
                    </span>
                    <div>
                        <flux:heading size="lg" level="2">{{ __('Danger Zone') }}</flux:heading>
                        <flux:text class="mt-1">
                            {{ __('Deleting this user permanently removes their account. Tasks assigned to them will become unassigned.') }}
                        </flux:text>
                    </div>
                </div>

                <div class="mt-4">
                    <flux:modal.trigger name="confirm-user-deletion">
                        <flux:button
                            variant="danger"
                            icon="trash"
                            x-data=""
                            x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')"
                            data-test="delete-user-button"
                        >
                            {{ __('Delete User') }}
                        </flux:button>
                    </flux:modal.trigger>
                </div>
            </section>

            <flux:modal name="confirm-user-deletion" focusable class="max-w-lg">
                <form wire:submit="deleteUser" class="space-y-6">
                    <div>
                        <flux:heading size="lg">{{ __('Delete user') }}</flux:heading>
                        <flux:subheading>
                            {{ __('Are you sure you want to delete :name? This action cannot be undone.', ['name' => $userModel->name]) }}
                        </flux:subheading>
                    </div>

                    <div class="flex justify-end gap-2">
                        <flux:modal.close>
                            <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                        </flux:modal.close>

                        <flux:button variant="danger" type="submit" data-test="confirm-delete-user-button">
                            {{ __('Delete User') }}
                        </flux:button>
                    </div>
                </form>
            </flux:modal>
        @endcan
    @endif
</div>
