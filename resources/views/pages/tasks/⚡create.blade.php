<?php

use App\Enums\Permission;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Board;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\BusinessContext;
use App\Services\ActivityLogger;
use App\Services\AttachmentManager;
use App\Services\NotificationDispatcher;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Create Task')] class extends Component
{
    use WithFileUploads;

    public string $title = '';

    public string $description = '';

    public string $project_id = '';

    public string $board_id = '';

    public string $assigned_user_id = '';

    /** @var array<int, int|string> */
    public array $assignee_ids = [];

    public string $status = 'pending';

    public string $priority = 'medium';

    public string $start_date = '';

    public string $due_date = '';

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $files = [];

    public function mount(): void
    {
        Gate::authorize('create', Task::class);

        $this->due_date = now()->addWeek()->toDateString();
    }

    /**
     * Get the projects a task can belong to.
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
            ->get();
    }

    /**
     * Get the boards for the selected project.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Board>
     */
    #[Computed]
    public function boards()
    {
        if ($this->project_id === '') {
            return Board::query()->whereRaw('1 = 0')->get();
        }

        return Board::query()
            ->where('project_id', $this->project_id)
            ->visibleTo(auth()->user())
            ->active()
            ->orderBy('name')
            ->get();
    }

    /**
     * Determine whether the user may attach files to the task being created.
     */
    #[Computed]
    public function canUploadAttachments(): bool
    {
        if (auth()->user()->hasPermission(Permission::UploadAttachments)) {
            return true;
        }

        $project = $this->project_id !== ''
            ? $this->projects->firstWhere('id', (int) $this->project_id)
            : null;

        if ($project === null) {
            return false;
        }

        $board = $this->board_id !== ''
            ? $this->boards->firstWhere('id', (int) $this->board_id)
            : null;

        return $board?->effectiveRoleFor(auth()->user())?->canContribute() === true
            || $project->effectiveRoleFor(auth()->user())?->canContribute() === true;
    }

    /**
     * Get the active users who can be assigned a task.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function users()
    {
        if (auth()->user()->isAdmin()) {
            return User::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get();
        }

        $businessId = $this->project_id !== ''
            ? Project::query()->whereKey($this->project_id)->value('business_id')
            : app(BusinessContext::class)->id();

        if ($businessId === null) {
            return User::query()->whereRaw('1 = 0')->get();
        }

        return User::query()
            ->where('is_active', true)
            ->whereHas('businesses', fn ($query) => $query
                ->where('businesses.id', $businessId)
                ->where('business_user.is_active', true))
            ->orderBy('name')
            ->get();
    }

    public function updatedProjectId(): void
    {
        $this->board_id = '';
        unset($this->boards, $this->users);
    }

    public function save(): void
    {
        Gate::authorize('create', Task::class);

        $attachmentManager = app(AttachmentManager::class);

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'project_id' => ['required', 'integer', Rule::in($this->projects->pluck('id')->all())],
            'board_id' => ['nullable', 'integer', Rule::exists('boards', 'id')->where('project_id', $this->project_id)],
            'assigned_user_id' => ['required', 'integer', Rule::in($this->users->pluck('id')->all())],
            'assignee_ids' => ['array'],
            'assignee_ids.*' => ['integer', Rule::in($this->users->pluck('id')->all())],
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            ...$attachmentManager->validationRules(),
        ]);

        $status = TaskStatus::from($validated['status']);
        $board = $validated['board_id'] !== null && $validated['board_id'] !== ''
            ? Board::query()->visibleTo(auth()->user())->findOrFail($validated['board_id'])
            : null;

        $column = $board?->columns()->where('maps_to', $status->value)->orderBy('position')->first();

        if ($this->files !== [] && ! $this->canUploadAttachments) {
            $this->addError('files', __('You do not have permission to upload attachments to this task.'));

            return;
        }

        $task = DB::transaction(function () use ($validated, $status, $board, $column): Task {
            $task = Task::create([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'project_id' => $validated['project_id'],
                'board_id' => $board?->id,
                'board_column_id' => $column?->id,
                'assigned_user_id' => $validated['assigned_user_id'],
                'status' => $status,
                'priority' => $validated['priority'],
                'start_date' => $validated['start_date'] ?? null,
                'due_date' => $validated['due_date'] ?? null,
                'completed_at' => $status->isCompleted() ? now() : null,
            ]);

            $task->syncAssignees([
                (int) $validated['assigned_user_id'],
                ...array_map('intval', $validated['assignee_ids'] ?? []),
            ]);

            return $task;
        });

        app(ActivityLogger::class)->log(
            $task,
            auth()->user(),
            'created',
            __(':name created this task.', ['name' => auth()->user()->name]),
        );

        if ($this->files !== []) {
            $attachmentManager->store($task, $this->files, auth()->user());
        }

        $task->load('assignees');

        if ($task->assignees->isNotEmpty()) {
            app(NotificationDispatcher::class)->taskAssigned($task, auth()->user(), $task->assignees);
        }

        Flux::toast(variant: 'success', text: __('Task ":title" created.', ['title' => $task->title]));

        $this->redirectRoute('tasks.index', navigate: true);
    }
}; ?>

<div class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header :title="__('Create Task')" :description="__('Create a task, assign it to teammates and set a deadline.')">
        <x-slot:actions>
            <flux:button :href="route('tasks.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <form wire:submit="save" class="tf-form-card" data-tutorial="task-form">
        <div class="flex items-center gap-3">
            <span class="tf-icon-tile-brand">
                <flux:icon name="clipboard-document-list" variant="micro" class="size-5" />
            </span>
            <div>
                <p class="tf-eyebrow">{{ __('Task details') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Give the work a clear title, owner and deadline.') }}</p>
            </div>
        </div>

        <flux:input wire:model="title" :label="__('Task Title')" type="text" required autofocus />

        <flux:textarea wire:model="description" :label="__('Description')" rows="4" :placeholder="__('Describe what needs to be done.')" />

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:select wire:model.live="project_id" :label="__('Project')" required>
                <flux:select.option value="">{{ __('Select a project') }}</flux:select.option>
                @foreach ($this->projects as $project)
                    <flux:select.option :value="$project->id">{{ $project->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="board_id" :label="__('Board')">
                <flux:select.option value="">{{ __('No board') }}</flux:select.option>
                @foreach ($this->boards as $board)
                    <flux:select.option :value="$board->id">{{ $board->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="assigned_user_id" :label="__('Primary Assignee')" required>
                <flux:select.option value="">{{ __('Select a user') }}</flux:select.option>
                @foreach ($this->users as $user)
                    <flux:select.option :value="$user->id">{{ $user->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="status" :label="__('Status')" required>
                @foreach (TaskStatus::cases() as $taskStatus)
                    <flux:select.option :value="$taskStatus->value">{{ $taskStatus->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="priority" :label="__('Priority')" required>
                @foreach (TaskPriority::cases() as $priority)
                    <flux:select.option :value="$priority->value">{{ $priority->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:input wire:model="start_date" :label="__('Start Date')" type="date" />

            <flux:input wire:model="due_date" :label="__('Due Date')" type="date" />
        </div>

        <div>
            <p class="tf-label mb-2">{{ __('Additional Assignees') }}</p>
            <div class="grid max-h-48 gap-2 overflow-y-auto rounded-xl border border-zinc-200 p-3 sm:grid-cols-2 dark:border-white/10">
                @foreach ($this->users as $user)
                    <label wire:key="create-assignee-{{ $user->id }}" class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-zinc-50 dark:hover:bg-white/5">
                        <flux:checkbox wire:model="assignee_ids" :value="$user->id" />
                        <flux:avatar :initials="$user->initials()" size="xs" />
                        <span class="truncate text-zinc-700 dark:text-zinc-200">{{ $user->name }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        @if ($this->canUploadAttachments)
            <div>
                <p class="tf-label mb-2">{{ __('Attachments') }}</p>

                <input
                    type="file"
                    wire:model="files"
                    multiple
                    class="block w-full cursor-pointer rounded-xl border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-600 file:me-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-brand-700 dark:border-white/10 dark:bg-zinc-900 dark:text-zinc-300 dark:file:bg-brand-500/10 dark:file:text-brand-300"
                />

                <p class="mt-1 text-xs text-zinc-400 dark:text-zinc-500">
                    {{ __('PDF, Office documents and images up to :size MB. Up to :count files.', [
                        'size' => (int) round(config('taskflow.attachments.max_size_kb') / 1024),
                        'count' => config('taskflow.attachments.max_files'),
                    ]) }}
                </p>

                @error('files')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror

                @error('files.*')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror

                @if ($files !== [])
                    <ul class="mt-2 space-y-1">
                        @foreach ($files as $file)
                            <li wire:key="create-file-{{ $loop->index }}" class="flex items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                                <flux:icon name="paper-clip" variant="micro" class="size-3.5" />
                                <span class="truncate">{{ $file->getClientOriginalName() }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        <div class="flex items-center justify-end gap-2">
            <flux:button :href="route('tasks.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>

            <flux:button type="submit" variant="primary" data-test="create-task-button">
                {{ __('Create Task') }}
            </flux:button>
        </div>
    </form>
</div>
