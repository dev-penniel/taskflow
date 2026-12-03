<?php

use App\Models\Tutorial;
use App\Support\LearningSettings;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Tutorial Preferences')] class extends Component
{
    public bool $enabled = true;

    public bool $autoIntro = true;

    public function mount(): void
    {
        $preferences = auth()->user()->tutorialPreferences();

        $this->enabled = (bool) $preferences['enabled'];
        $this->autoIntro = (bool) $preferences['auto_intro'];
    }

    /**
     * Get the tutorials available to the current user.
     *
     * @return \Illuminate\Support\Collection<int, Tutorial>
     */
    #[Computed]
    public function tutorials()
    {
        return Tutorial::query()
            ->active()
            ->orderBy('position')
            ->orderBy('title')
            ->get()
            ->filter(fn (Tutorial $tutorial) => $tutorial->isAvailableTo(auth()->user()))
            ->values();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'enabled' => ['boolean'],
            'autoIntro' => ['boolean'],
        ]);

        $user = auth()->user();

        $user->update([
            'tutorial_preferences' => [
                ...$user->tutorialPreferences(),
                'enabled' => $validated['enabled'],
                'auto_intro' => $validated['autoIntro'],
            ],
        ]);

        Flux::toast(variant: 'success', text: __('Tutorial preferences saved.'));
    }

    public function dismissOnboardingPrompt(): void
    {
        auth()->user()->dismissOnboardingPrompt();

        Flux::toast(variant: 'success', text: __('Onboarding prompt dismissed. You can still launch tours from the list above.'));
    }

    public function resetMyProgress(): void
    {
        auth()->user()->tutorialProgress()->delete();

        Flux::toast(variant: 'success', text: __('Your tutorial progress has been reset.'));
    }
}; ?>

@php
    $user = auth()->user();
    $tutorialsEnabled = LearningSettings::tutorialsEnabled();
    $knowledgeBaseEnabled = LearningSettings::knowledgeBaseEnabled() || $user->can('manage-learning');
    $preferences = $user->tutorialPreferences();
@endphp

<div class="space-y-6">
    <x-page-header
        :title="__('Tutorials')"
        :description="__('Choose whether TaskFlow offers guided walkthroughs, and restart any tour whenever you like.')"
    >
        @if ($knowledgeBaseEnabled)
            <x-slot:actions>
                <flux:button :href="route('help.index')" variant="ghost" icon="book-open" wire:navigate>
                    {{ __('Help Centre') }}
                </flux:button>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if (! $tutorialsEnabled)
        <div class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50/70 p-4 text-sm text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-200">
            <flux:icon name="pause-circle" variant="micro" class="mt-0.5 size-4 shrink-0" />
            <p>{{ __('Guided tutorials are currently turned off for the whole workspace.') }}</p>
        </div>
    @endif

    <form wire:submit="save" class="tf-form-card">
        <div class="flex items-center gap-3">
            <span class="tf-icon-tile-amber">
                <flux:icon name="play-circle" variant="micro" class="size-5" />
            </span>
            <div>
                <p class="tf-eyebrow">{{ __('Guided tutorials') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Tours highlight the interface and explain each step in context. They are always optional.') }}</p>
            </div>
        </div>

        <div class="divide-y divide-zinc-100 dark:divide-white/5">
            <div class="flex items-start justify-between gap-4 py-4">
                <div>
                    <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ __('Enable guided tutorials') }}</p>
                    <p class="mt-0.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $knowledgeBaseEnabled ? __('Turn this off to stop tours from starting. You can still read every guide.') : __('Turn this off to stop tours from starting.') }}</p>
                </div>

                <flux:switch wire:model="enabled" :label="__('On')" />
            </div>

            <div class="flex items-start justify-between gap-4 py-4">
                <div>
                    <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ __('First-time introductions') }}</p>
                    <p class="mt-0.5 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Allow eligible tours to offer themselves once, on your first visit.') }}</p>
                </div>

                <flux:switch wire:model="autoIntro" :label="__('On')" :disabled="! $enabled" />
            </div>
        </div>

        <div class="flex items-center justify-end gap-2">
            <flux:button type="submit" variant="primary" icon="check">
                {{ __('Save preferences') }}
            </flux:button>
        </div>
    </form>

    <section class="tf-panel">
        <div class="tf-panel-header">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile-brand">
                    <flux:icon name="list-bullet" variant="micro" class="size-5" />
                </span>
                <div>
                    <flux:heading size="sm" level="2">{{ __('Your tours') }}</flux:heading>
                    <flux:text class="text-sm">{{ __('Launch any tour that matches your role and permissions.') }}</flux:text>
                </div>
            </div>
        </div>

        @if ($this->tutorials->isEmpty())
            <div class="p-5">
                <x-empty-state
                    icon="play-circle"
                    :heading="__('No tours for your role yet')"
                    :description="$knowledgeBaseEnabled
                        ? __('There are no guided tours assigned to your current role or permissions. The Help Centre guides are always available.')
                        : __('There are no guided tours assigned to your current role or permissions.')"
                >
                    @if ($knowledgeBaseEnabled)
                        <x-slot:action>
                            <flux:button :href="route('help.index')" variant="primary" size="sm" icon="book-open" wire:navigate>
                                {{ __('Read the guides') }}
                            </flux:button>
                        </x-slot:action>
                    @endif
                </x-empty-state>
            </div>
        @else
            <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                @foreach ($this->tutorials as $tutorial)
                    @php
                        $progress = $tutorial->progressFor($user);
                        $isCompleted = $progress?->completed_at !== null;
                        $isInProgress = $progress !== null && ! $isCompleted && $progress->dismissed_at === null;
                    @endphp

                    <li wire:key="settings-tutorial-{{ $tutorial->id }}" class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex items-start gap-3">
                            <span class="tf-icon-tile-amber size-9">
                                <flux:icon :name="$tutorial->icon ?: 'play-circle'" variant="micro" class="size-4.5" />
                            </span>
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $tutorial->title }}</p>
                                    <flux:badge size="sm" :color="$isCompleted ? 'green' : ($isInProgress ? 'blue' : 'zinc')">
                                        {{ $isCompleted ? __('Completed') : ($isInProgress ? __('In progress') : __('Not started')) }}
                                    </flux:badge>
                                </div>
                                <p class="mt-0.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $tutorial->description }}</p>
                            </div>
                        </div>

                        <flux:button
                            :href="route('help.tutorials.start', $tutorial)"
                            variant="ghost"
                            size="sm"
                            :icon="$isCompleted ? 'arrow-path' : 'play'"
                            wire:navigate
                            :disabled="! $enabled || ! $tutorialsEnabled"
                        >
                            {{ $isCompleted ? __('Restart') : ($isInProgress ? __('Continue') : __('Start')) }}
                        </flux:button>
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="border-t border-zinc-200/70 px-5 py-4 dark:border-white/10">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ __('Reset my progress') }}</p>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('Tours you have completed or dismissed will be offered again.') }}
                    </p>
                </div>

                <flux:button
                    wire:click="resetMyProgress"
                    wire:confirm="{{ __('Reset your tutorial progress?') }}"
                    variant="ghost"
                    size="sm"
                    icon="arrow-path"
                >
                    {{ __('Reset progress') }}
                </flux:button>
            </div>
        </div>
    </section>

    <section class="tf-panel">
        <div class="tf-panel-header">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile-brand">
                    <flux:icon name="sparkles" variant="micro" class="size-5" />
                </span>
                <div>
                    <flux:heading size="sm" level="2">{{ __('Onboarding prompt') }}</flux:heading>
                    <flux:text class="text-sm">{{ __('The small welcome prompt on the dashboard that offers a first tour.') }}</flux:text>
                </div>
            </div>
        </div>

        <div class="flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-sm font-semibold text-zinc-900 dark:text-white">
                    {{ $preferences['onboarding_prompt_dismissed'] ? __('Prompt dismissed') : __('Prompt is active') }}
                </p>
                <p class="mt-0.5 text-sm text-zinc-500 dark:text-zinc-400">
                    {{ $preferences['onboarding_prompt_dismissed']
                        ? __('You will not see the welcome prompt again. You can still start tours above.')
                        : __('You may see a welcome prompt on the dashboard until you dismiss it.') }}
                </p>
            </div>

            @if (! $preferences['onboarding_prompt_dismissed'])
                <flux:button wire:click="dismissOnboardingPrompt" variant="ghost" size="sm" icon="x-mark">
                    {{ __('Dismiss prompt') }}
                </flux:button>
            @endif
        </div>
    </section>
</div>
