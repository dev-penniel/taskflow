<?php

use App\Enums\BoardStatus;
use App\Models\Board;
use App\Models\Project;
use App\Services\ActivityLogger;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Create Board')] class extends Component
{
    #[Url(history: true)]
    public string $project = '';

    public string $project_id = '';

    public string $name = '';

    public string $description = '';

    public string $status = 'active';

    public string $due_date = '';

    public function mount(): void
    {
        Gate::authorize('create', Board::class);

        if ($this->project !== '') {
            $this->project_id = $this->project;
        }

        $this->due_date = now()->addMonth()->toDateString();
    }

    /**
     * Get the projects in which the user can create boards.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Project>
     */
    #[Computed]
    public function projects()
    {
        return Project::query()
            ->visibleTo(auth()->user())
            ->whereNull('archived_at')
            ->orderBy('name')
            ->get()
            ->filter(fn (Project $project) => $project->isManageableBy(auth()->user()))
            ->values();
    }

    public function save(): void
    {
        Gate::authorize('create', Board::class);

        $validated = $this->validate([
            'project_id' => ['required', 'integer', Rule::exists('projects', 'id')],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::enum(BoardStatus::class)],
            'due_date' => ['nullable', 'date'],
        ]);

        $project = Project::query()->findOrFail($validated['project_id']);

        abort_unless($project->isManageableBy(auth()->user()), 403);

        $board = DB::transaction(function () use ($validated, $project): Board {
            $board = Board::create([
                ...$validated,
                'business_id' => $project->business_id,
                'created_by' => auth()->id(),
            ]);

            $board->members()->syncWithoutDetaching([
                auth()->id() => ['role' => 'manager'],
            ]);

            $board->createDefaultColumns();

            return $board;
        });

        app(ActivityLogger::class)->log(
            $board,
            auth()->user(),
            'created',
            __(':name created the board.', ['name' => auth()->user()->name]),
        );

        Flux::toast(variant: 'success', text: __('Board ":name" created.', ['name' => $board->name]));

        $this->redirectRoute('boards.show', $board, navigate: true);
    }
}; ?>

<div class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header :title="__('Create Board')" :description="__('Set up a workflow board inside a project.')">
        <x-slot:actions>
            <flux:button :href="route('boards.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <form wire:submit="save" class="tf-form-card" data-tutorial="board-form">
        <div class="flex items-center gap-3">
            <span class="tf-icon-tile-brand">
                <flux:icon name="view-columns" variant="micro" class="size-5" />
            </span>
            <div>
                <p class="tf-eyebrow">{{ __('Board details') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Choose the project, name the board and set a target date.') }}</p>
            </div>
        </div>

        <flux:select wire:model="project_id" :label="__('Project')" required>
            <flux:select.option value="">{{ __('Select a project') }}</flux:select.option>
            @foreach ($this->projects as $project)
                <flux:select.option :value="$project->id">{{ $project->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:input wire:model="name" :label="__('Board Name')" type="text" required autofocus />

        <flux:textarea wire:model="description" :label="__('Description')" rows="3" :placeholder="__('What workflow does this board manage?')" />

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:select wire:model="status" :label="__('Status')" required>
                @foreach (BoardStatus::cases() as $boardStatus)
                    <flux:select.option :value="$boardStatus->value">{{ $boardStatus->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:input wire:model="due_date" :label="__('Due Date')" type="date" />
        </div>

        <div class="rounded-2xl border border-brand-100 bg-brand-50/50 p-4 text-sm text-brand-800 dark:border-brand-500/20 dark:bg-brand-500/5 dark:text-brand-200">
            {{ __('New boards start with To Do, In Progress, Review and Completed columns. You can customise them after creation.') }}
        </div>

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        <div class="flex items-center justify-end gap-2">
            <flux:button :href="route('boards.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>

            <flux:button type="submit" variant="primary" data-test="create-board-button">
                {{ __('Create Board') }}
            </flux:button>
        </div>
    </form>
</div>
