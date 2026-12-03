<?php

use App\Enums\BusinessRole;
use App\Enums\BusinessStatus;
use App\Models\Business;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Create Business')] class extends Component
{
    public string $name = '';

    public string $description = '';

    public string $status = 'active';

    public function mount(): void
    {
        Gate::authorize('create', Business::class);
    }

    public function save(): void
    {
        Gate::authorize('create', Business::class);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'string', 'in:active,inactive'],
        ]);

        $business = DB::transaction(function () use ($validated): Business {
            $business = Business::create([
                ...$validated,
                'created_by' => auth()->id(),
            ]);

            $business->members()->attach(auth()->id(), [
                'role' => BusinessRole::BusinessAdmin->value,
                'is_active' => true,
            ]);

            return $business;
        });

        session(['current_business_id' => $business->id]);

        Flux::toast(variant: 'success', text: __('Business ":name" created.', ['name' => $business->name]));

        $this->redirectRoute('businesses.edit', $business, navigate: true);
    }
}; ?>

<div class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header :title="__('Create Business')" :description="__('Set up a workspace for an organisation, then add projects and boards.')">
        <x-slot:actions>
            <flux:button :href="route('businesses.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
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
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Name the organisation and choose whether it is active.') }}</p>
            </div>
        </div>

        <flux:input wire:model="name" :label="__('Business Name')" type="text" required autofocus />

        <flux:textarea wire:model="description" :label="__('Description')" rows="4" :placeholder="__('What does this business do?')" />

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

            <flux:button type="submit" variant="primary" data-test="create-business-button">
                {{ __('Create Business') }}
            </flux:button>
        </div>
    </form>
</div>
