<?php

use App\Models\Tutorial;
use App\Models\TutorialProgress;
use App\Models\TutorialStep;
use App\Support\LearningSettings;
use Flux\Flux;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public ?int $tutorialId = null;

    public bool $preview = false;

    public bool $visible = false;

    public bool $showResume = false;

    public int $stepIndex = 0;

    public string $currentRouteName = '';

    public function mount(): void
    {
        $user = auth()->user();

        if ($user === null) {
            return;
        }

        $this->currentRouteName = request()->route()?->getName() ?? '';

        $tutorialId = session('tutorial.active_id');
        $preview = (bool) session('tutorial.preview', false);

        if ($tutorialId === null) {
            return;
        }

        $tutorial = Tutorial::query()->find($tutorialId);

        if ($tutorial === null || ! $this->canOpen($tutorial, $preview)) {
            $this->forgetSession();

            return;
        }

        $this->open($tutorial, $preview);
    }

    /**
     * Get the tutorial being played.
     */
    #[Computed]
    public function tutorial(): ?Tutorial
    {
        return $this->tutorialId !== null
            ? Tutorial::query()->find($this->tutorialId)
            : null;
    }

    /**
     * Get the steps visible to the current user.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, TutorialStep>
     */
    #[Computed]
    public function steps()
    {
        $tutorial = $this->tutorial;

        return $tutorial !== null
            ? $tutorial->visibleStepsFor(auth()->user())
            : collect();
    }

    /**
     * Get the step currently on screen.
     */
    #[Computed]
    public function step(): ?TutorialStep
    {
        return $this->steps->get($this->stepIndex);
    }

    /**
     * Determine whether the tutorial can be opened for this user.
     */
    protected function canOpen(Tutorial $tutorial, bool $preview): bool
    {
        if ($preview) {
            return auth()->user()->can('preview', $tutorial);
        }

        return LearningSettings::tutorialsEnabled()
            && auth()->user()->wantsTutorials()
            && $tutorial->isAvailableTo(auth()->user());
    }

    /**
     * Load the tutorial state.
     */
    protected function open(Tutorial $tutorial, bool $preview): void
    {
        $steps = $tutorial->visibleStepsFor(auth()->user());

        if ($steps->isEmpty()) {
            $this->forgetSession();

            return;
        }

        $this->tutorialId = $tutorial->id;
        $this->preview = $preview;

        if ($preview) {
            $this->stepIndex = min((int) session('tutorial.preview_step', 0), $steps->count() - 1);
        } else {
            $progress = $tutorial->progressFor(auth()->user());

            if ($progress === null) {
                $progress = $tutorial->progress()->create([
                    'user_id' => auth()->id(),
                    'current_step' => 0,
                    'started_at' => now(),
                    'last_seen_at' => now(),
                ]);
            } elseif ($progress->completed_at !== null || $progress->dismissed_at !== null) {
                $progress->update([
                    'current_step' => 0,
                    'started_at' => now(),
                    'completed_at' => null,
                    'dismissed_at' => null,
                    'last_seen_at' => now(),
                ]);
            } else {
                $progress->update(['last_seen_at' => now()]);
            }

            $this->stepIndex = min($progress->current_step, $steps->count() - 1);
        }

        $this->syncVisibility();
    }

    /**
     * Update the visible state for the current route.
     */
    protected function syncVisibility(): void
    {
        $step = $this->step;

        if ($step === null) {
            $this->visible = false;
            $this->showResume = false;

            return;
        }

        $this->visible = $this->stepMatchesRoute($step);
        $this->showResume = ! $this->visible;
    }

    /**
     * Determine whether the step belongs on the current page.
     */
    protected function stepMatchesRoute(TutorialStep $step): bool
    {
        return blank($step->route_pattern) || $step->route_pattern === $this->currentRouteName;
    }

    /**
     * Move to the next step or finish the tutorial.
     */
    public function next(): void
    {
        $steps = $this->steps;
        $nextIndex = $this->stepIndex + 1;

        if ($nextIndex >= $steps->count()) {
            $this->complete();

            return;
        }

        if (! $this->preview) {
            $this->progress()?->update([
                'current_step' => $nextIndex,
                'last_seen_at' => now(),
            ]);
        }

        $this->stepIndex = $nextIndex;
        $this->rememberPreviewStep();
        $nextStep = $steps->get($nextIndex);

        if ($nextStep !== null && ! $this->stepMatchesRoute($nextStep)) {
            $this->redirectToStepRoute($nextStep);

            return;
        }

        $this->syncVisibility();
    }

    /**
     * Move to the previous step.
     */
    public function previous(): void
    {
        if ($this->stepIndex === 0) {
            return;
        }

        $previousIndex = $this->stepIndex - 1;

        if (! $this->preview) {
            $this->progress()?->update([
                'current_step' => $previousIndex,
                'last_seen_at' => now(),
            ]);
        }

        $this->stepIndex = $previousIndex;
        $this->rememberPreviewStep();
        $previousStep = $this->steps->get($previousIndex);

        if ($previousStep !== null && ! $this->stepMatchesRoute($previousStep)) {
            $this->redirectToStepRoute($previousStep);

            return;
        }

        $this->syncVisibility();
    }

    /**
     * Skip the current step without dismissing the whole tutorial.
     */
    public function skipStep(): void
    {
        $this->next();
    }

    /**
     * Finish the tutorial and record completion.
     */
    public function complete(): void
    {
        if (! $this->preview) {
            $this->progress()?->update([
                'current_step' => $this->steps->count(),
                'completed_at' => now(),
                'dismissed_at' => null,
                'last_seen_at' => now(),
            ]);
        }

        $this->forgetSession();
        $this->visible = false;
        $this->showResume = false;
        $this->tutorialId = null;

        Flux::toast(
            variant: 'success',
            text: $this->preview ? __('Tutorial preview finished.') : __('Tutorial complete. You can restart it any time from your tutorial settings.'),
        );
    }

    /**
     * Dismiss the tutorial so it is not offered again automatically.
     */
    public function dismiss(): void
    {
        if (! $this->preview) {
            $this->progress()?->update([
                'dismissed_at' => now(),
                'last_seen_at' => now(),
            ]);
        }

        $this->forgetSession();
        $this->visible = false;
        $this->showResume = false;
        $this->tutorialId = null;

        Flux::toast(
            variant: 'success',
            text: $this->preview
                ? __('Preview closed.')
                : __('Tutorial dismissed. You can restart it from your tutorial settings.'),
        );
    }

    /**
     * Close the player and keep the current progress.
     */
    public function close(): void
    {
        $this->forgetSession();
        $this->visible = false;
        $this->showResume = false;
        $this->tutorialId = null;
    }

    /**
     * Resume a paused tutorial on its current step.
     */
    public function resume(): void
    {
        $step = $this->step;

        if ($step === null) {
            $this->close();

            return;
        }

        if (! $this->stepMatchesRoute($step)) {
            $this->redirectToStepRoute($step);

            return;
        }

        $this->visible = true;
        $this->showResume = false;
    }

    /**
     * Restart the tutorial from the first step.
     */
    public function restart(): void
    {
        if (! $this->preview) {
            $this->progress()?->update([
                'current_step' => 0,
                'started_at' => now(),
                'completed_at' => null,
                'dismissed_at' => null,
                'last_seen_at' => now(),
            ]);
        }

        $this->stepIndex = 0;
        $this->rememberPreviewStep();
        $firstStep = $this->steps->first();

        if ($firstStep !== null && ! $this->stepMatchesRoute($firstStep)) {
            $this->redirectToStepRoute($firstStep);

            return;
        }

        $this->visible = true;
        $this->showResume = false;
    }

    /**
     * Remember the preview step so it survives a page change.
     */
    protected function rememberPreviewStep(): void
    {
        if ($this->preview) {
            session()->put('tutorial.preview_step', $this->stepIndex);
        }
    }

    /**
     * Get the current user's progress record.
     */
    protected function progress(): ?TutorialProgress
    {
        if ($this->tutorialId === null) {
            return null;
        }

        return TutorialProgress::query()
            ->where('user_id', auth()->id())
            ->where('tutorial_id', $this->tutorialId)
            ->first();
    }

    /**
     * Redirect to the page a step belongs to.
     */
    protected function redirectToStepRoute(TutorialStep $step): void
    {
        $routeName = $step->route_pattern;

        if ($routeName !== null && Route::has($routeName)) {
            $this->redirect(route($routeName), navigate: true);

            return;
        }

        $this->syncVisibility();
    }

    /**
     * Clear the active tutorial from the session.
     */
    protected function forgetSession(): void
    {
        session()->forget(['tutorial.active_id', 'tutorial.preview', 'tutorial.preview_step']);
    }
}; ?>

@php
    $step = $this->step;
    $stepCount = $this->steps->count();
    $isLastStep = $step !== null && $this->stepIndex >= $stepCount - 1;
@endphp

<div>
    @if ($visible && $step)
        <div
            wire:key="tutorial-overlay-{{ $step->id }}-{{ $stepIndex }}"
            x-data="{
                target: @js($step->target_selector),
                placement: @js($step->placement ?: 'auto'),
                box: { show: false, top: 0, left: 0, width: 0, height: 0 },
                tip: { top: 0, left: 0 },
                init() {
                    this.$nextTick(() => this.position());
                    this._onResize = () => this.position();
                    window.addEventListener('resize', this._onResize);
                    this.$nextTick(() => this.$refs.tip?.focus());
                },
                destroy() {
                    window.removeEventListener('resize', this._onResize);
                },
                position() {
                    const element = this.target ? document.querySelector(this.target) : null;
                    const tipWidth = Math.min(384, window.innerWidth - 32);

                    if (!element) {
                        this.box.show = false;
                        this.tip = {
                            top: Math.max(16, (window.innerHeight / 2) - 170),
                            left: Math.max(16, (window.innerWidth - tipWidth) / 2),
                        };
                        return;
                    }

                    element.scrollIntoView({ block: 'center', behavior: 'smooth' });

                    this.$nextTick(() => {
                        const rect = element.getBoundingClientRect();
                        const padding = 8;
                        const tipHeight = 260;
                        const gap = 16;

                        this.box = {
                            show: true,
                            top: rect.top - padding,
                            left: rect.left - padding,
                            width: rect.width + padding * 2,
                            height: rect.height + padding * 2,
                        };

                        let top = rect.bottom + gap;
                        let left = rect.left + (rect.width / 2) - (tipWidth / 2);

                        if (this.placement === 'top' || (this.placement === 'auto' && top + tipHeight > window.innerHeight - 16)) {
                            top = rect.top - tipHeight - gap;
                        }

                        if (this.placement === 'left') {
                            top = rect.top + (rect.height / 2) - (tipHeight / 2);
                            left = rect.left - tipWidth - gap;
                        }

                        if (this.placement === 'right') {
                            top = rect.top + (rect.height / 2) - (tipHeight / 2);
                            left = rect.right + gap;
                        }

                        if (this.placement === 'center') {
                            top = (window.innerHeight / 2) - (tipHeight / 2);
                            left = (window.innerWidth - tipWidth) / 2;
                        }

                        top = Math.max(16, Math.min(top, window.innerHeight - tipHeight - 16));
                        left = Math.max(16, Math.min(left, window.innerWidth - tipWidth - 16));

                        this.tip = { top, left };
                    });
                }
            }"
            x-on:keydown.escape.window="$wire.close()"
            x-on:keydown.arrow-right.window="$wire.next()"
            x-on:keydown.arrow-left.window="$wire.previous()"
            role="dialog"
            aria-modal="true"
            aria-label="{{ __('Guided tutorial') }}"
            class="fixed inset-0 z-[80]"
        >
            <div x-show="!box.show" class="absolute inset-0 bg-zinc-950/60" x-transition.opacity></div>

            <div
                x-show="box.show"
                x-transition.opacity
                class="pointer-events-none fixed rounded-2xl border-2 border-brand-300 ring-4 ring-brand-400/30 transition-all duration-200"
                :style="`top:${box.top}px;left:${box.left}px;width:${box.width}px;height:${box.height}px;box-shadow:0 0 0 9999px rgba(9,9,11,0.62);`"
            ></div>

            <div
                x-ref="tip"
                tabindex="-1"
                class="fixed z-10 w-[min(24rem,calc(100vw-2rem))] rounded-2xl border border-white/10 bg-zinc-900 p-5 text-white shadow-2xl outline-none"
                :style="`top:${tip.top}px;left:${tip.left}px;`"
            >
                <div class="flex items-center justify-between gap-3">
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-2 py-0.5 text-[10px] font-semibold tracking-[0.12em] text-white/80 uppercase">
                        <flux:icon name="sparkles" variant="micro" class="size-3 text-mint-200" />
                        {{ $preview ? __('Preview') : __('Guided tour') }}
                    </span>

                    <button type="button" wire:click="close" class="rounded-lg p-1 text-white/50 transition hover:bg-white/10 hover:text-white" aria-label="{{ __('Exit tutorial') }}">
                        <flux:icon name="x-mark" variant="micro" class="size-4" />
                    </button>
                </div>

                <div class="mt-3 flex items-center gap-2">
                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-white/10">
                        <div class="h-full rounded-full bg-gradient-to-r from-brand-400 to-mint-300 transition-all duration-300" style="width: {{ $stepCount > 0 ? (($stepIndex + 1) / $stepCount) * 100 : 0 }}%"></div>
                    </div>
                    <span class="text-[11px] font-medium text-white/60">{{ $stepIndex + 1 }} / {{ $stepCount }}</span>
                </div>

                <h2 class="mt-4 text-base font-semibold">{{ $step->title }}</h2>
                <p class="mt-1.5 whitespace-pre-line text-sm leading-6 text-white/70">{{ $step->body }}</p>

                <div class="mt-5 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            wire:click="previous"
                            @disabled($stepIndex === 0)
                            class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-white/70 transition hover:bg-white/10 hover:text-white disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            {{ __('Back') }}
                        </button>

                        <button
                            type="button"
                            wire:click="skipStep"
                            class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-white/50 transition hover:bg-white/10 hover:text-white"
                        >
                            {{ __('Skip step') }}
                        </button>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            wire:click="dismiss"
                            class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-white/50 transition hover:bg-white/10 hover:text-white"
                        >
                            {{ __('Skip tour') }}
                        </button>

                        <button
                            type="button"
                            wire:click="next"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3 py-1.5 text-xs font-bold text-brand-700 transition hover:bg-brand-50"
                        >
                            {{ $isLastStep ? __('Finish') : __('Next') }}
                            <flux:icon name="arrow-right" variant="micro" class="size-3.5" />
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($showResume && $step)
        <div class="fixed right-4 bottom-4 z-[75] w-[min(22rem,calc(100vw-2rem))] rounded-2xl border border-brand-200 bg-white p-4 shadow-xl dark:border-brand-500/30 dark:bg-zinc-900">
            <div class="flex items-start gap-3">
                <span class="tf-icon-tile-brand size-9">
                    <flux:icon name="pause-circle" variant="micro" class="size-4.5" />
                </span>

                <div class="min-w-0 flex-1">
                    <p class="text-xs font-semibold tracking-[0.12em] text-brand-600 uppercase dark:text-brand-300">{{ __('Tour paused') }}</p>
                    <p class="mt-1 text-sm font-semibold text-zinc-900 dark:text-white">{{ $step->title }}</p>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ __('The next step is on another page.') }}</p>

                    <div class="mt-3 flex items-center gap-2">
                        <button type="button" wire:click="resume" class="rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-brand-700">
                            {{ __('Continue tour') }}
                        </button>
                        <button type="button" wire:click="close" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-zinc-500 transition hover:bg-zinc-100 dark:text-zinc-400 dark:hover:bg-white/10">
                            {{ __('Exit') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
