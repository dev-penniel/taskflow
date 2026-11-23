<?php

use Livewire\Component;

new class extends Component {}; ?>

<section class="mt-8">
    <div class="tf-danger-zone">
        <div class="flex items-start gap-3">
            <span class="tf-icon-tile-red">
                <flux:icon name="exclamation-triangle" variant="micro" class="size-5" />
            </span>
            <div>
                <flux:heading>{{ __('Delete account') }}</flux:heading>
                <flux:subheading>{{ __('Delete your account and all of its resources') }}</flux:subheading>

                <div class="mt-4">
                    <flux:modal.trigger name="confirm-user-deletion">
                        <flux:button variant="danger" icon="trash" data-test="delete-user-button">
                            {{ __('Delete account') }}
                        </flux:button>
                    </flux:modal.trigger>
                </div>
            </div>
        </div>
    </div>

    <livewire:pages::settings.delete-user-modal />
</section>
