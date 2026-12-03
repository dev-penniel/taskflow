<?php

use App\Models\Tutorial;
use App\Models\TutorialStep;
use App\Support\Audience;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Tutorial Editor')] class extends Component
{
    public ?Tutorial $tutorial = null;

    public string $title = '';

    public string $description = '';

    public string $icon = 'sparkles';

    /** @var array<string, array<int, string>> */
    public array $audiences = [];

    public bool $is_active = true;

    public bool $auto_introduce = false;

    public int $position = 0;

    public ?int $estimated_minutes = null;

    /** @var array<int, array<string, mixed>> */
    public array $steps = [];

    /** @var array<int, int> */
    public array $removedStepIds = [];

    public function mount(?Tutorial $tutorial = null): void
    {
        Gate::authorize($tutorial ? 'update' : 'create', $tutorial ?? Tutorial::class);

        $this->tutorial = $tutorial;
        $this->audiences = Audience::normalize($tutorial?->audiences);

        if ($tutorial === null) {
            $this->addStep();

            return;
        }

        $this->title = $tutorial->title;
        $this->description = $tutorial->description ?? '';
        $this->icon = $tutorial->icon ?? 'sparkles';
        $this->is_active = $tutorial->is_active;
        $this->auto_introduce = $tutorial->auto_introduce;
        $this->position = $tutorial->position;
        $this->estimated_minutes = $tutorial->estimated_minutes;

        $this->steps = $tutorial->steps
            ->map(fn (TutorialStep $step) => [
                'key' => 'step-'.$step->id,
                'id' => $step->id,
                'title' => $step->title,
                'body' => $step->body,
                'target_selector' => $step->target_selector ?? '',
                'route_pattern' => $step->route_pattern ?? '',
                'placement' => $step->placement,
                'audiences' => Audience::normalize($step->audiences),
                'position' => $step->position,
            ])
            ->values()
            ->all();

        if ($this->steps === []) {
            $this->addStep();
        }
    }

    /**
     * The pages a tutorial step can point to.
     *
     * @return array<string, string>
     */
    public function routeOptions(): array
    {
        return [
            'dashboard' => __('Dashboard'),
            'my-tasks.index' => __('My tasks'),
            'projects.index' => __('Projects'),
            'boards.index' => __('Boards'),
            'tasks.index' => __('Tasks'),
            'users.index' => __('Users'),
            'reports.index' => __('Reports'),
            'businesses.index' => __('Businesses'),
            'notifications.index' => __('Notifications'),
            'help.index' => __('Help Centre'),
            'profile.edit' => __('Profile settings'),
            'tutorials.edit' => __('Tutorial settings'),
        ];
    }

    /**
     * The placements available to a tooltip.
     *
     * @return array<string, string>
     */
    public function placements(): array
    {
        return [
            'auto' => __('Automatic'),
            'top' => __('Above the element'),
            'bottom' => __('Below the element'),
            'left' => __('Left of the element'),
            'right' => __('Right of the element'),
            'center' => __('Centred on screen'),
        ];
    }

    /**
     * Get the audience option groups used by the form.
     *
     * @return array<int, array{key: string, label: string, options: array<int, array{value: string, label: string}>}>
     */
    #[Computed]
    public function audienceGroups(): array
    {
        return Audience::optionGroups();
    }

    public function addStep(): void
    {
        $this->steps[] = [
            'key' => 'step-'.Str::uuid()->toString(),
            'id' => null,
            'title' => '',
            'body' => '',
            'target_selector' => '',
            'route_pattern' => 'dashboard',
            'placement' => 'auto',
            'audiences' => Audience::normalize([]),
            'position' => count($this->steps),
        ];
    }

    public function removeStep(int $index): void
    {
        if (! isset($this->steps[$index])) {
            return;
        }

        $stepId = $this->steps[$index]['id'] ?? null;

        if ($stepId !== null) {
            $this->removedStepIds[] = (int) $stepId;
        }

        unset($this->steps[$index]);
        $this->steps = array_values($this->steps);
        $this->reindexSteps();
    }

    public function moveStepUp(int $index): void
    {
        if ($index < 1 || ! isset($this->steps[$index - 1])) {
            return;
        }

        [$this->steps[$index - 1], $this->steps[$index]] = [$this->steps[$index], $this->steps[$index - 1]];
        $this->reindexSteps();
    }

    public function moveStepDown(int $index): void
    {
        if (! isset($this->steps[$index + 1])) {
            return;
        }

        [$this->steps[$index + 1], $this->steps[$index]] = [$this->steps[$index], $this->steps[$index + 1]];
        $this->reindexSteps();
    }

    protected function reindexSteps(): void
    {
        $this->steps = collect($this->steps)
            ->values()
            ->map(fn (array $step, int $index) => [...$step, 'position' => $index])
            ->all();
    }

    public function save(): void
    {
        Gate::authorize($this->tutorial ? 'update' : 'create', $this->tutorial ?? Tutorial::class);

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:500'],
            'icon' => ['nullable', 'string', 'max:100'],
            'audiences' => ['array'],
            'audiences.*' => ['array'],
            'audiences.*.*' => ['string'],
            'is_active' => ['boolean'],
            'auto_introduce' => ['boolean'],
            'position' => ['integer', 'min:0'],
            'estimated_minutes' => ['nullable', 'integer', 'min:1', 'max:60'],
            'steps' => ['required', 'array', 'min:1'],
            'steps.*.id' => ['nullable', 'integer'],
            'steps.*.title' => ['required', 'string', 'max:160'],
            'steps.*.body' => ['required', 'string'],
            'steps.*.target_selector' => ['nullable', 'string', 'max:200'],
            'steps.*.route_pattern' => ['nullable', 'string', 'max:120'],
            'steps.*.placement' => ['required', Rule::in(array_keys($this->placements()))],
            'steps.*.audiences' => ['array'],
            'steps.*.audiences.*' => ['array'],
            'steps.*.audiences.*.*' => ['string'],
        ]);

        $attributes = [
            'title' => $validated['title'],
            'description' => $validated['description'] ?: null,
            'icon' => $validated['icon'] ?: null,
            'audiences' => Audience::normalize($validated['audiences'] ?? []),
            'is_active' => $validated['is_active'],
            'auto_introduce' => $validated['auto_introduce'],
            'position' => $validated['position'],
            'estimated_minutes' => $validated['estimated_minutes'],
        ];

        if ($this->tutorial === null) {
            $tutorial = Tutorial::create($attributes);
        } else {
            $tutorial = $this->tutorial;
            $tutorial->update($attributes);
        }

        if ($this->removedStepIds !== []) {
            $tutorial->steps()->whereKey($this->removedStepIds)->delete();
            $this->removedStepIds = [];
        }

        foreach ($validated['steps'] as $index => $stepData) {
            $stepAttributes = [
                'title' => $stepData['title'],
                'body' => $stepData['body'],
                'target_selector' => $stepData['target_selector'] ?: null,
                'route_pattern' => $stepData['route_pattern'] ?: null,
                'placement' => $stepData['placement'],
                'audiences' => Audience::normalize($stepData['audiences'] ?? []),
                'position' => $index,
            ];

            $stepId = $stepData['id'] ?? null;

            if ($stepId !== null) {
                $tutorial->steps()->whereKey($stepId)->update($stepAttributes);
            } else {
                $tutorial->steps()->create($stepAttributes);
            }
        }

        Flux::toast(variant: 'success', text: __('Tutorial saved.'));

        $this->redirectRoute('learning.tutorials.index', navigate: true);
    }

    public function delete(): void
    {
        if ($this->tutorial === null) {
            return;
        }

        Gate::authorize('delete', $this->tutorial);

        $this->tutorial->delete();

        Flux::toast(variant: 'success', text: __('Tutorial deleted.'));

        $this->redirectRoute('learning.tutorials.index', navigate: true);
    }
}; ?>

<div class="space-y-6">
    <x-page-header
        :title="$tutorial ? __('Edit tutorial') : __('New tutorial')"
        :description="__('Guide people one step at a time. Each step can highlight an element on a specific page.')"
    >
        <x-slot:actions>
            <flux:button :href="route('learning.tutorials.index')" variant="ghost" icon="arrow-left" wire:navigate>
                {{ __('Back to tutorials') }}
            </flux:button>

            @if ($tutorial)
                <flux:button :href="route('learning.tutorials.preview', $tutorial)" variant="ghost" icon="eye" wire:navigate>
                    {{ __('Preview') }}
                </flux:button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <form wire:submit="save" class="space-y-6">
        <section class="tf-form-card">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile-amber">
                    <flux:icon name="play-circle" variant="micro" class="size-5" />
                </span>
                <div>
                    <p class="tf-eyebrow">{{ __('Tutorial details') }}</p>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Set the promise of the tour and who should see it.') }}</p>
                </div>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="title" :label="__('Title')" type="text" required />

                <flux:input wire:model="icon" :label="__('Icon')" type="text" :description="__('A Heroicon name')" />

                <div class="sm:col-span-2">
                    <flux:textarea wire:model="description" :label="__('Description')" rows="2" :description="__('Explain what someone will be able to do after the tour.')" />
                </div>

                <flux:input wire:model="position" :label="__('Display order')" type="number" min="0" />

                <flux:input wire:model="estimated_minutes" :label="__('Estimated minutes')" type="number" min="1" max="60" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:switch wire:model="is_active" :label="__('Active')" :description="__('Inactive tutorials are hidden from learners.')" />
                <flux:switch wire:model="auto_introduce" :label="__('First-time introduction')" :description="__('Offer this tour automatically to eligible people on their first dashboard visit.')" />
            </div>

            <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

            <div>
                <p class="tf-eyebrow">{{ __('Audience') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Leave every box empty to offer the tour to everyone. Otherwise it appears when any selected role or permission matches.') }}</p>

                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                    @foreach ($this->audienceGroups as $group)
                        <div class="rounded-xl border border-zinc-200/80 bg-zinc-50/60 p-4 dark:border-white/10 dark:bg-white/[0.03]">
                            <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $group['label'] }}</p>

                            <div class="mt-3 grid gap-2 sm:grid-cols-2">
                                @foreach ($group['options'] as $option)
                                    <label class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300">
                                        <input
                                            type="checkbox"
                                            wire:model="audiences.{{ $group['key'] }}"
                                            value="{{ $option['value'] }}"
                                            class="size-4 rounded border-zinc-300 text-brand-600 focus:ring-brand-500 dark:border-white/20 dark:bg-white/10"
                                        >
                                        {{ $option['label'] }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="tf-panel">
            <div class="tf-panel-header">
                <div class="flex items-center gap-3">
                    <span class="tf-icon-tile-brand">
                        <flux:icon name="list-bullet" variant="micro" class="size-5" />
                    </span>
                    <div>
                        <flux:heading size="sm" level="2">{{ __('Steps') }}</flux:heading>
                        <flux:text class="text-sm">{{ trans_choice(':count step|:count steps', count($steps)) }} {{ __('in this tour') }}</flux:text>
                    </div>
                </div>

                <flux:button wire:click="addStep" type="button" variant="primary" size="sm" icon="plus">
                    {{ __('Add step') }}
                </flux:button>
            </div>

            <div class="space-y-4 p-5">
                @foreach ($steps as $index => $step)
                    <div wire:key="{{ $step['key'] }}" class="rounded-2xl border border-zinc-200/80 bg-zinc-50/40 p-4 dark:border-white/10 dark:bg-white/[0.03]">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="flex size-7 items-center justify-center rounded-lg bg-brand-100 text-xs font-bold text-brand-700 dark:bg-brand-500/20 dark:text-brand-200">
                                    {{ $index + 1 }}
                                </span>
                                <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ __('Step :number', ['number' => $index + 1]) }}</p>
                            </div>

                            <div class="flex items-center gap-1">
                                <flux:button wire:click="moveStepUp({{ $index }})" type="button" variant="ghost" size="xs" icon="arrow-up" :disabled="$index === 0">
                                    <span class="sr-only">{{ __('Move up') }}</span>
                                </flux:button>
                                <flux:button wire:click="moveStepDown({{ $index }})" type="button" variant="ghost" size="xs" icon="arrow-down" :disabled="$index === count($steps) - 1">
                                    <span class="sr-only">{{ __('Move down') }}</span>
                                </flux:button>
                                <flux:button wire:click="removeStep({{ $index }})" type="button" variant="ghost" size="xs" icon="trash" class="text-red-600! dark:text-red-400!" :disabled="count($steps) === 1">
                                    <span class="sr-only">{{ __('Remove step') }}</span>
                                </flux:button>
                            </div>
                        </div>

                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <flux:input wire:model="steps.{{ $index }}.title" :label="__('Step title')" type="text" required />
                            </div>

                            <div class="sm:col-span-2">
                                <flux:textarea wire:model="steps.{{ $index }}.body" :label="__('What should the learner know?')" rows="3" required />
                            </div>

                            <flux:input wire:model="steps.{{ $index }}.target_selector" :label="__('Highlight element')" type="text" :description="__('A CSS selector such as #task-pipeline or [data-tutorial=nav-help]. Leave blank to centre the tooltip.')" />

                            <flux:select wire:model="steps.{{ $index }}.route_pattern" :label="__('Page')">
                                <flux:select.option value="">{{ __('Current page') }}</flux:select.option>
                                @foreach ($this->routeOptions() as $routeName => $routeLabel)
                                    <flux:select.option :value="$routeName">{{ $routeLabel }}</flux:select.option>
                                @endforeach
                            </flux:select>

                            <flux:select wire:model="steps.{{ $index }}.placement" :label="__('Tooltip placement')">
                                @foreach ($this->placements() as $placementValue => $placementLabel)
                                    <flux:select.option :value="$placementValue">{{ $placementLabel }}</flux:select.option>
                                @endforeach
                            </flux:select>

                            <div>
                                <p class="mb-2 text-[11px] font-semibold tracking-[0.12em] text-zinc-500 uppercase dark:text-zinc-400">{{ __('Step audience') }}</p>
                                <details class="rounded-xl border border-zinc-200/80 bg-white/70 p-3 dark:border-white/10 dark:bg-white/[0.03]">
                                    <summary class="cursor-pointer text-sm font-medium text-zinc-700 dark:text-zinc-200">{{ __('Limit this step (optional)') }}</summary>

                                    <div class="mt-3 space-y-3">
                                        @foreach ($this->audienceGroups as $group)
                                            <div>
                                                <p class="text-xs font-semibold text-zinc-500 dark:text-zinc-400">{{ $group['label'] }}</p>
                                                <div class="mt-1 grid gap-1">
                                                    @foreach ($group['options'] as $option)
                                                        <label class="flex items-center gap-2 text-xs text-zinc-600 dark:text-zinc-300">
                                                            <input
                                                                type="checkbox"
                                                                wire:model="steps.{{ $index }}.audiences.{{ $group['key'] }}"
                                                                value="{{ $option['value'] }}"
                                                                class="size-3.5 rounded border-zinc-300 text-brand-600 focus:ring-brand-500 dark:border-white/20 dark:bg-white/10"
                                                            >
                                                            {{ $option['label'] }}
                                                        </label>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </details>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                @if ($tutorial)
                    <flux:button wire:click="delete" wire:confirm="{{ __('Delete this tutorial and all of its progress?') }}" type="button" variant="ghost" icon="trash" class="text-red-600! dark:text-red-400!">
                        {{ __('Delete tutorial') }}
                    </flux:button>
                @endif
            </div>

            <div class="flex items-center justify-end gap-2">
                <flux:button :href="route('learning.tutorials.index')" variant="ghost" wire:navigate>
                    {{ __('Cancel') }}
                </flux:button>
                <flux:button type="submit" variant="primary" icon="check">
                    {{ $tutorial ? __('Save tutorial') : __('Create tutorial') }}
                </flux:button>
            </div>
        </div>
    </form>
</div>
