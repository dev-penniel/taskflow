<?php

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

new #[Title('Edit Task')] class extends Component
{
    use WithFileUploads;

    public Task $taskModel;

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

    public function mount(Task $task): void
    {
        Gate::authorize('update', $task);

        $this->taskModel = $task;
        $this->title = $task->title;
        $this->description = $task->description ?? '';
        $this->project_id = (string) $task->project_id;
        $this->board_id = (string) $task->board_id;
        $this->assigned_user_id = (string) $task->assigned_user_id;
        $this->assignee_ids = $task->assignees()
            ->whereKeyNot($task->assigned_user_id)
            ->pluck('users.id')
            ->all();
        $this->status = $task->status->value;
        $this->priority = $task->priority->value;
        $this->start_date = $task->start_date?->toDateString() ?? '';
        $this->due_date = $task->due_date?->toDateString() ?? '';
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
        return Board::query()
            ->where('project_id', $this->project_id)
            ->visibleTo(auth()->user())
            ->orderBy('name')
            ->get();
    }

    /**
     * Get the users who can be assigned a task.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function users()
    {
        $currentAssigneeIds = $this->taskModel->assignees()->pluck('users.id')->all();

        if (auth()->user()->isAdmin()) {
            return User::query()
                ->where(function ($query) use ($currentAssigneeIds): void {
                    $query->where('is_active', true)
                        ->orWhereIn('id', $currentAssigneeIds);
                })
                ->orderBy('name')
                ->get();
        }

        $businessId = $this->project_id !== ''
            ? Project::query()->whereKey($this->project_id)->value('business_id')
            : app(BusinessContext::class)->id();

        if ($businessId === null) {
            return User::query()
                ->whereIn('id', $currentAssigneeIds)
                ->orderBy('name')
                ->get();
        }

        return User::query()
            ->where(function ($query) use ($businessId, $currentAssigneeIds): void {
                $query->where(function ($query) use ($businessId): void {
                    $query->where('is_active', true)
                        ->whereHas('businesses', fn ($members) => $members
                            ->where('businesses.id', $businessId)
                            ->where('business_user.is_active', true));
                })->orWhereIn('id', $currentAssigneeIds);
            })
            ->orderBy('name')
            ->get();
    }

    /**
     * Get the files attached to the task.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, \App\Models\Attachment>
     */
    #[Computed]
    public function attachments()
    {
        return $this->taskModel->attachments()->with('user')->latest()->get();
    }

    public function updatedProjectId(): void
    {
        $this->board_id = '';
        unset($this->boards, $this->users);
    }

    public function save(): void
    {
        Gate::authorize('update', $this->taskModel);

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

        $newStatus = TaskStatus::from($validated['status']);
        $newPriority = TaskPriority::from($validated['priority']);

        $oldStatus = $this->taskModel->status;
        $oldPriority = $this->taskModel->priority;
        $oldDueDate = $this->taskModel->due_date?->toDateString();
        $oldAssigneeIds = $this->taskModel->assignees()->pluck('users.id')->map(fn ($id) => (int) $id)->all();

        $board = $validated['board_id'] !== null && $validated['board_id'] !== ''
            ? Board::query()->visibleTo(auth()->user())->findOrFail($validated['board_id'])
            : null;

        $column = $board?->columns()->where('maps_to', $newStatus->value)->orderBy('position')->first();

        $assigneeIds = array_values(array_unique(array_map('intval', [
            (int) $validated['assigned_user_id'],
            ...($validated['assignee_ids'] ?? []),
        ])));

        DB::transaction(function () use ($validated, $newStatus, $board, $column, $assigneeIds): void {
            $task = Task::whereKey($this->taskModel->id)->lockForUpdate()->firstOrFail();

            $task->update([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'project_id' => $validated['project_id'],
                'board_id' => $board?->id,
                'board_column_id' => $column?->id,
                'assigned_user_id' => $validated['assigned_user_id'],
                'status' => $newStatus,
                'priority' => $validated['priority'],
                'start_date' => $validated['start_date'] ?? null,
                'due_date' => $validated['due_date'] ?? null,
                'completed_at' => $newStatus->isCompleted()
                    ? ($task->completed_at ?? now())
                    : null,
            ]);

            $task->syncAssignees($assigneeIds);

            $this->taskModel = $task;
        });

        if ($this->files !== []) {
            Gate::authorize('upload', $this->taskModel);

            $attachmentManager->store($this->taskModel, $this->files, auth()->user());
            $this->reset('files');
        }

        $logger = app(ActivityLogger::class);

        if ($oldStatus !== $newStatus) {
            $logger->log(
                $this->taskModel,
                auth()->user(),
                $newStatus->isCompleted() ? 'completed' : 'status_changed',
                __(':name moved this task from :from to :to.', [
                    'name' => auth()->user()->name,
                    'from' => $oldStatus->label(),
                    'to' => $newStatus->label(),
                ]),
                ['from' => $oldStatus->value, 'to' => $newStatus->value],
            );

            app(NotificationDispatcher::class)->statusChanged(
                $this->taskModel,
                auth()->user(),
                $oldStatus->label(),
                $newStatus->label(),
            );
        }

        if ($oldPriority !== $newPriority) {
            $logger->log(
                $this->taskModel,
                auth()->user(),
                'priority_changed',
                __(':name changed the priority from :from to :to.', [
                    'name' => auth()->user()->name,
                    'from' => $oldPriority->label(),
                    'to' => $newPriority->label(),
                ]),
                ['from' => $oldPriority->value, 'to' => $newPriority->value],
            );
        }

        $newDueDate = $this->taskModel->due_date?->toDateString();

        if ($oldDueDate !== $newDueDate) {
            $logger->log(
                $this->taskModel,
                auth()->user(),
                'deadline_changed',
                __(':name changed the due date.', ['name' => auth()->user()->name]),
                ['from' => $oldDueDate, 'to' => $newDueDate],
            );
        }

        $newAssigneeIds = $this->taskModel->assignees()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        $addedAssigneeIds = array_values(array_diff($newAssigneeIds, $oldAssigneeIds));

        if ($addedAssigneeIds !== []) {
            $addedAssignees = $this->taskModel->assignees()->whereKey($addedAssigneeIds)->get();

            $logger->log(
                $this->taskModel,
                auth()->user(),
                'assigned',
                __(':name updated the assignees.', ['name' => auth()->user()->name]),
                ['added' => $addedAssigneeIds],
            );

            app(NotificationDispatcher::class)->taskAssigned(
                $this->taskModel,
                auth()->user(),
                $addedAssignees,
            );
        }

        $this->taskModel->refresh()->load(['assignees', 'board', 'column']);
        $this->status = $this->taskModel->status->value;
        $this->priority = $this->taskModel->priority->value;

        Flux::toast(variant: 'success', text: __('Task updated.'));
    }

    public function deleteAttachment(int $attachmentId): void
    {
        $attachment = $this->taskModel->attachments()->findOrFail($attachmentId);

        Gate::authorize('delete', $attachment);

        app(AttachmentManager::class)->delete($attachment, auth()->user());

        unset($this->attachments);

        Flux::toast(variant: 'success', text: __('Attachment deleted.'));
    }

    public function deleteTask(): void
    {
        Gate::authorize('delete', $this->taskModel);

        $title = $this->taskModel->title;

        $this->taskModel->delete();

        $this->dispatch('close-modal', name: 'confirm-task-deletion');

        Flux::toast(variant: 'success', text: __('Task ":title" deleted.', ['title' => $title]));

        $this->redirectRoute('tasks.index', navigate: true);
    }
}; ?>

<div class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header
        :title="__('Edit Task')"
        :description="__('Update the details, assignment and progress for :title.', ['title' => $taskModel->title])"
    >
        <x-slot:actions>
            <flux:button :href="route('tasks.show', $taskModel)" variant="ghost" icon="eye" wire:navigate>
                {{ __('View Task') }}
            </flux:button>

            <flux:button :href="route('tasks.index')" variant="ghost" wire:navigate>
                {{ __('Back to Tasks') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <form wire:submit="save" class="tf-form-card">
        <div class="flex items-center gap-3">
            <span class="tf-icon-tile-brand">
                <flux:icon name="clipboard-document-list" variant="micro" class="size-5" />
            </span>
            <div>
                <p class="tf-eyebrow">{{ __('Task details') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Update the work item, assignment and progress.') }}</p>
            </div>
        </div>

        <flux:input wire:model="title" :label="__('Task Title')" type="text" required />

        <flux:textarea wire:model="description" :label="__('Description')" rows="4" />

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:select wire:model.live="project_id" :label="__('Project')" required>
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
                    @if ($user->id !== (int) $assigned_user_id)
                        <label wire:key="edit-assignee-{{ $user->id }}" class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-zinc-50 dark:hover:bg-white/5">
                            <flux:checkbox wire:model="assignee_ids" :value="$user->id" />
                            <flux:avatar :initials="$user->initials()" size="xs" />
                            <span class="truncate text-zinc-700 dark:text-zinc-200">{{ $user->name }}</span>
                        </label>
                    @endif
                @endforeach
            </div>
        </div>

        <div>
            <div class="flex items-center justify-between gap-2">
                <p class="tf-label">{{ __('Attachments') }}</p>
                <span class="text-xs text-zinc-400 dark:text-zinc-500">
                    {{ trans_choice(':count file|:count files', $this->attachments->count()) }}
                </span>
            </div>

            @if ($this->attachments->isNotEmpty())
                <ul class="mt-2 divide-y divide-zinc-100 rounded-xl border border-zinc-200 dark:divide-white/5 dark:border-white/10">
                    @foreach ($this->attachments as $attachment)
                        <li wire:key="edit-attachment-{{ $attachment->id }}" class="flex items-center justify-between gap-3 px-3 py-2.5">
                            <div class="flex min-w-0 items-center gap-2.5">
                                @if ($attachment->isImage())
                                    <img src="{{ $attachment->previewUrl() }}" alt="{{ $attachment->original_name }}" class="size-9 shrink-0 rounded-lg object-cover" loading="lazy">
                                @else
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-[10px] font-bold text-brand-700 dark:bg-brand-500/10 dark:text-brand-300">
                                        {{ $attachment->extension() }}
                                    </span>
                                @endif

                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-zinc-800 dark:text-zinc-100">{{ $attachment->original_name }}</p>
                                    <p class="text-xs text-zinc-400 dark:text-zinc-500">
                                        {{ $attachment->humanSize() }} &middot; {{ $attachment->user->name }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center gap-1">
                                <flux:button :href="$attachment->downloadUrl()" variant="ghost" size="xs" icon="arrow-down-tray" :tooltip="__('Download')" />

                                @can('delete', $attachment)
                                    <flux:button
                                        variant="ghost"
                                        size="xs"
                                        icon="trash"
                                        class="text-red-600! dark:text-red-400!"
                                        :tooltip="__('Delete')"
                                        wire:click="deleteAttachment({{ $attachment->id }})"
                                        wire:confirm="{{ __('Delete this attachment?') }}"
                                    />
                                @endcan
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif

            @can('upload', $taskModel)
                <input
                    type="file"
                    wire:model="files"
                    multiple
                    class="mt-3 block w-full cursor-pointer rounded-xl border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-600 file:me-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-brand-700 dark:border-white/10 dark:bg-zinc-900 dark:text-zinc-300 dark:file:bg-brand-500/10 dark:file:text-brand-300"
                />

                <p class="mt-1 text-xs text-zinc-400 dark:text-zinc-500">
                    {{ __('Add PDF, Office documents or images up to :size MB. Up to :count files.', [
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
                            <li wire:key="edit-file-{{ $loop->index }}" class="flex items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                                <flux:icon name="paper-clip" variant="micro" class="size-3.5" />
                                <span class="truncate">{{ $file->getClientOriginalName() }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endcan
        </div>

        @if ($taskModel->completed_at)
            <flux:text class="text-sm">
                {{ __('Completed on :date', ['date' => $taskModel->completed_at->format('M j, Y g:ia')]) }}
            </flux:text>
        @endif

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        <div class="flex items-center justify-end gap-2">
            <flux:button :href="route('tasks.index')" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>

            <flux:button type="submit" variant="primary" data-test="update-task-button">
                {{ __('Save Changes') }}
            </flux:button>
        </div>
    </form>

    @can('delete', $taskModel)
        <section class="tf-danger-zone">
            <div class="flex items-start gap-3">
                <span class="tf-icon-tile-red">
                    <flux:icon name="exclamation-triangle" variant="micro" class="size-5" />
                </span>
                <div>
                    <flux:heading size="lg" level="2">{{ __('Danger Zone') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Deleting this task cannot be undone.') }}</flux:text>
                </div>
            </div>

            <div class="mt-4">
                <flux:modal.trigger name="confirm-task-deletion">
                    <flux:button
                        variant="danger"
                        icon="trash"
                        x-data=""
                        x-on:click.prevent="$dispatch('open-modal', 'confirm-task-deletion')"
                        data-test="delete-task-button"
                    >
                        {{ __('Delete Task') }}
                    </flux:button>
                </flux:modal.trigger>
            </div>
        </section>

        <flux:modal name="confirm-task-deletion" focusable class="max-w-lg">
            <form wire:submit="deleteTask" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Delete task') }}</flux:heading>
                    <flux:subheading>
                        {{ __('Are you sure you want to delete :title? This action cannot be undone.', ['title' => $taskModel->title]) }}
                    </flux:subheading>
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>

                    <flux:button variant="danger" type="submit" data-test="confirm-delete-task-button">
                        {{ __('Delete Task') }}
                    </flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</div>
