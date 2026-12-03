<?php

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Create User')] class extends Component
{
    use PasswordValidationRules, ProfileValidationRules;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $role = 'user';

    public bool $is_active = true;

    /** @var array<int, string> */
    public array $permissions = [];

    public function mount(): void
    {
        Gate::authorize('create', User::class);
    }

    public function save(): void
    {
        Gate::authorize('create', User::class);

        $canAssignPermissions = auth()->user()->can('assignPermissions', User::class);

        $rules = [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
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

        $validated = $this->validate($rules);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => $validated['role'],
            'is_active' => $validated['is_active'],
            'permissions' => $canAssignPermissions ? array_values(array_unique($validated['permissions'] ?? [])) : [],
        ]);

        $user->email_verified_at = now();
        $user->save();

        Flux::toast(variant: 'success', text: __('User ":name" created.', ['name' => $user->name]));

        $this->redirectRoute('users.index', navigate: true);
    }
}; ?>

<div class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header :title="__('Create User')" :description="__('Add a new person to the TaskFlow workspace.')">
        <x-slot:actions>
            <flux:button :href="route('users.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <form wire:submit="save" class="tf-form-card" data-tutorial="user-form">
        <div class="flex items-center gap-3">
            <span class="tf-icon-tile-brand">
                <flux:icon name="user-plus" variant="micro" class="size-5" />
            </span>
            <div>
                <p class="tf-eyebrow">{{ __('Account details') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Create a login and choose what this person can access.') }}</p>
            </div>
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <flux:input wire:model="email" :label="__('Email Address')" type="email" required autocomplete="email" />

            <flux:input wire:model="password" :label="__('Password')" type="password" required autocomplete="new-password" />

            <flux:input wire:model="password_confirmation" :label="__('Confirm Password')" type="password" required autocomplete="new-password" />

            <flux:select wire:model="role" :label="__('Role')" required>
                @foreach (UserRole::cases() as $userRole)
                    @if ($userRole !== UserRole::Admin || auth()->user()->isAdmin())
                        <flux:select.option :value="$userRole->value">{{ $userRole->label() }}</flux:select.option>
                    @endif
                @endforeach
            </flux:select>

            <div class="flex items-end pb-1">
                <flux:switch wire:model="is_active" :label="__('Account is active')" :description="__('Inactive users cannot sign in.')" />
            </div>
        </div>

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        @if (auth()->user()->can('assignPermissions', User::class))
            <div>
                <p class="tf-eyebrow">{{ __('Granular permissions') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('Global roles and workspace roles already grant access. Add explicit permissions only when this person needs an extra capability.') }}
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
                    {{ __('Only administrators can assign granular permissions. New accounts start with role-based access only.') }}
                </p>
            </div>
        @endif

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        <div class="flex items-center justify-end gap-2">
            <flux:button :href="route('users.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>

            <flux:button type="submit" variant="primary" data-test="create-user-button">
                {{ __('Create User') }}
            </flux:button>
        </div>
    </form>
</div>
