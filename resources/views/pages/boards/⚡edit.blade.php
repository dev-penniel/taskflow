<?php

use App\Enums\BoardStatus;
use App\Enums\MemberRole;
use App\Enums\TaskStatus;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\NotificationDispatcher;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Edit Board')] class extends Component
{
    public Board $board;

    public string $name = '';

    public string $description = '';

    public string $status = 'active';

    public string $due_date = '';

    public string $newColumnName = '';

    public string $newColumnColor = 'zinc';

    public string $newColumnMapsTo = 'pending';

    public bool $newColumnIsCompleted = false;

    public ?int $editingColumnId = null;

    public string $editingColumnName = '';

    public string $editingColumnColor = 'zinc';

    public string $editingColumnMapsTo = 'pending';

    public bool $editingColumnIsCompleted = false;

    public string $member_id = '';

    public string $member_role = 'member';

    public function mount(Board $board): void
    {
        Gate::authorize('update', $board);

        $this->board = $board->load(['business', 'project']);
        $this->name = $board->name;
        $this->description = $board->description ?? '';
        $this->status = $board->status->value;
        $this->due_date = $board->due_date?->toDateString() ?? '';
    }

    /**
     * Get the workflow columns.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, BoardColumn>
     */
    #[Computed]
    public function columns()
    {
        return $this->board->columns()->withCount('tasks')->get();
    }

    /**
     * Get the board members.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function members()
    {
        return $this->board->members()->orderBy('name')->get();
    }

    /**
     * Get business and project members who can join the board.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    #[Computed]
    public function availableUsers()
    {
        $businessUsers = $this->board->business->members()
            ->where('users.is_active', true)
            ->where('business_user.is_active', true)
            ->get();

        $projectUsers = $this->board->project->members()->where('users.is_active', true)->get();

        return $businessUsers
            ->merge($projectUsers)
            ->unique('id')
            ->whereNotIn('id', $this->members->pluck('id'))
            ->sortBy('name')
            ->values();
    }

    public function save(): void
    {
        Gate::authorize('update', $this->board);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::enum(BoardStatus::class)],
            'due_date' => ['nullable', 'date'],
        ]);

        $previousStatus = $this->board->status;
        $newStatus = BoardStatus::from($validated['status']);

        $this->board->update([
            ...$validated,
            'completed_at' => $newStatus->isCompleted() ? ($this->board->completed_at ?? now()) : null,
        ]);

        if ($previousStatus !== $newStatus) {
            app(ActivityLogger::class)->log(
                $this->board,
                auth()->user(),
                'status_changed',
                __(':name changed the board status from :from to :to.', [
                    'name' => auth()->user()->name,
                    'from' => $previousStatus->label(),
                    'to' => $newStatus->label(),
                ]),
                ['from' => $previousStatus->value, 'to' => $newStatus->value],
            );

            app(NotificationDispatcher::class)->statusChanged(
                $this->board,
                auth()->user(),
                $previousStatus->label(),
                $newStatus->label(),
            );
        }

        Flux::toast(variant: 'success', text: __('Board updated.'));
    }

    public function addColumn(): void
    {
        Gate::authorize('manageColumns', $this->board);

        $validated = $this->validate([
            'newColumnName' => [
                'required',
                'string',
                'max:255',
                Rule::unique('board_columns', 'name')->where('board_id', $this->board->id),
            ],
            'newColumnColor' => ['required', 'string', 'in:zinc,blue,amber,green,purple,red'],
            'newColumnMapsTo' => ['required', Rule::enum(TaskStatus::class)],
            'newColumnIsCompleted' => ['boolean'],
        ]);

        $base = Str::slug($validated['newColumnName']) ?: 'column';
        $slug = $base;
        $suffix = 2;

        while ($this->board->columns()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        $this->board->columns()->create([
            'name' => $validated['newColumnName'],
            'slug' => $slug,
            'position' => (int) $this->board->columns()->max('position') + 1,
            'color' => $validated['newColumnColor'],
            'maps_to' => $validated['newColumnMapsTo'],
            'is_completed' => $validated['newColumnIsCompleted'],
        ]);

        $this->reset('newColumnName', 'newColumnColor', 'newColumnMapsTo', 'newColumnIsCompleted');
        $this->newColumnColor = 'zinc';
        $this->newColumnMapsTo = TaskStatus::Pending->value;

        unset($this->columns);

        Flux::toast(variant: 'success', text: __('Column added.'));
    }

    public function startEditingColumn(int $columnId): void
    {
        Gate::authorize('manageColumns', $this->board);

        $column = $this->board->columns()->findOrFail($columnId);

        $this->editingColumnId = $column->id;
        $this->editingColumnName = $column->name;
        $this->editingColumnColor = $column->color;
        $this->editingColumnMapsTo = $column->maps_to->value;
        $this->editingColumnIsCompleted = $column->is_completed;
    }

    public function saveColumn(): void
    {
        Gate::authorize('manageColumns', $this->board);

        if ($this->editingColumnId === null) {
            return;
        }

        $column = $this->board->columns()->findOrFail($this->editingColumnId);

        $validated = $this->validate([
            'editingColumnName' => [
                'required',
                'string',
                'max:255',
                Rule::unique('board_columns', 'name')
                    ->where('board_id', $this->board->id)
                    ->ignore($column->id),
            ],
            'editingColumnColor' => ['required', 'string', 'in:zinc,blue,amber,green,purple,red'],
            'editingColumnMapsTo' => ['required', Rule::enum(TaskStatus::class)],
            'editingColumnIsCompleted' => ['boolean'],
        ]);

        $column->update([
            'name' => $validated['editingColumnName'],
            'color' => $validated['editingColumnColor'],
            'maps_to' => $validated['editingColumnMapsTo'],
            'is_completed' => $validated['editingColumnIsCompleted'],
        ]);

        $this->reset('editingColumnId', 'editingColumnName', 'editingColumnColor', 'editingColumnMapsTo', 'editingColumnIsCompleted');
        unset($this->columns);

        Flux::toast(variant: 'success', text: __('Column updated.'));
    }

    public function cancelEditingColumn(): void
    {
        $this->reset('editingColumnId', 'editingColumnName', 'editingColumnColor', 'editingColumnMapsTo', 'editingColumnIsCompleted');
    }

    public function moveColumn(int $columnId, string $direction): void
    {
        Gate::authorize('manageColumns', $this->board);

        $column = $this->board->columns()->findOrFail($columnId);

        $other = $direction === 'up'
            ? $this->board->columns()->where('position', '<', $column->position)->orderByDesc('position')->first()
            : $this->board->columns()->where('position', '>', $column->position)->orderBy('position')->first();

        if ($other === null) {
            return;
        }

        DB::transaction(function () use ($column, $other): void {
            $position = $column->position;

            $column->update(['position' => $other->position]);
            $other->update(['position' => $position]);
        });

        unset($this->columns);
    }

    public function deleteColumn(int $columnId): void
    {
        Gate::authorize('manageColumns', $this->board);

        if ($this->board->columns()->count() <= 1) {
            Flux::toast(variant: 'danger', text: __('A board needs at least one column.'));

            return;
        }

        $column = $this->board->columns()->findOrFail($columnId);

        if ($column->tasks()->exists()) {
            Flux::toast(variant: 'danger', text: __('Move the tasks out of this column before deleting it.'));

            return;
        }

        $column->delete();
        unset($this->columns);

        Flux::toast(variant: 'success', text: __('Column deleted.'));
    }

    public function addMember(): void
    {
        Gate::authorize('manageMembers', $this->board);

        $validated = $this->validate([
            'member_id' => [
                'required',
                'integer',
                Rule::in($this->availableUsers->pluck('id')->all()),
                Rule::notIn($this->board->members()->pluck('users.id')->all()),
            ],
            'member_role' => ['required', Rule::enum(MemberRole::class)],
        ]);

        $this->board->members()->attach($validated['member_id'], ['role' => $validated['member_role']]);

        $member = User::query()->findOrFail($validated['member_id']);

        app(NotificationDispatcher::class)->boardMemberAdded($this->board, auth()->user(), $member);

        $this->reset('member_id', 'member_role');
        $this->member_role = MemberRole::Member->value;

        unset($this->members, $this->availableUsers);

        Flux::toast(variant: 'success', text: __('Board member added.'));
    }

    public function updateMemberRole(int $userId, string $role): void
    {
        Gate::authorize('manageMembers', $this->board);

        $validated = validator(
            ['role' => $role],
            ['role' => ['required', Rule::enum(MemberRole::class)]],
        )->validate();

        $this->board->members()->updateExistingPivot($userId, ['role' => $validated['role']]);

        unset($this->members);

        Flux::toast(variant: 'success', text: __('Board role updated.'));
    }

    public function removeMember(int $userId): void
    {
        Gate::authorize('manageMembers', $this->board);

        $managerCount = $this->board->members()
            ->wherePivot('role', MemberRole::Manager->value)
            ->count();

        $member = $this->board->members()->whereKey($userId)->firstOrFail();

        if ($member->pivot->role === MemberRole::Manager->value && $managerCount <= 1) {
            Flux::toast(variant: 'danger', text: __('A board needs at least one manager.'));

            return;
        }

        $this->board->members()->detach($userId);
        unset($this->members, $this->availableUsers);

        Flux::toast(variant: 'success', text: __('Board member removed.'));
    }

    public function deleteBoard(): void
    {
        Gate::authorize('delete', $this->board);

        $name = $this->board->name;

        $this->board->delete();

        $this->dispatch('close-modal', name: 'confirm-board-deletion');

        Flux::toast(variant: 'success', text: __('Board ":name" deleted.', ['name' => $name]));

        $this->redirectRoute('boards.index', navigate: true);
    }
}; ?>

<div class="mx-auto w-full max-w-4xl space-y-6">
    <x-page-header
        :title="__('Edit Board')"
        :description="__('Update :name, its workflow columns and who can access it.', ['name' => $board->name])"
    >
        <x-slot:actions>
            <flux:button :href="route('boards.show', $board)" variant="ghost" icon="eye" wire:navigate>
                {{ __('View Board') }}
            </flux:button>

            <flux:button :href="route('boards.index')" variant="ghost" wire:navigate>
                {{ __('Back to Boards') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <form wire:submit="save" class="tf-form-card">
        <div class="flex items-center gap-3">
            <span class="tf-icon-tile-brand">
                <flux:icon name="view-columns" variant="micro" class="size-5" />
            </span>
            <div>
                <p class="tf-eyebrow">{{ __('Board details') }}</p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Keep the board scope, status and deadline current.') }}</p>
            </div>
        </div>

        <flux:input wire:model="name" :label="__('Board Name')" type="text" required />

        <flux:textarea wire:model="description" :label="__('Description')" rows="3" />

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:select wire:model="status" :label="__('Status')" required>
                @foreach (BoardStatus::cases() as $boardStatus)
                    <flux:select.option :value="$boardStatus->value">{{ $boardStatus->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:input wire:model="due_date" :label="__('Due Date')" type="date" />
        </div>

        <div class="h-px bg-zinc-100 dark:bg-white/5"></div>

        <div class="flex items-center justify-end gap-2">
            <flux:button :href="route('boards.show', $board)" variant="ghost" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>

            <flux:button type="submit" variant="primary" data-test="update-board-button">
                {{ __('Save Changes') }}
            </flux:button>
        </div>
    </form>

    <section class="tf-panel">
        <div class="tf-panel-header">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile-mint size-9">
                    <flux:icon name="view-columns" variant="micro" class="size-4.5" />
                </span>
                <div>
                    <flux:heading size="sm" level="2">{{ __('Workflow Columns') }}</flux:heading>
                    <flux:text class="text-sm">{{ __('Map each column to a task status and arrange the flow.') }}</flux:text>
                </div>
            </div>
        </div>

        <div class="tf-panel-body space-y-4">
            @can('manageColumns', $board)
                <form wire:submit="addColumn" class="grid gap-3 rounded-2xl border border-dashed border-brand-200 bg-brand-50/40 p-4 sm:grid-cols-2 dark:border-brand-500/20 dark:bg-brand-500/5">
                    <flux:input wire:model="newColumnName" :label="__('Column name')" required />

                    <flux:select wire:model="newColumnColor" :label="__('Colour')">
                        @foreach (['zinc' => 'Zinc', 'blue' => 'Blue', 'amber' => 'Amber', 'green' => 'Green', 'purple' => 'Purple', 'red' => 'Red'] as $value => $label)
                            <flux:select.option :value="$value">{{ __($label) }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:select wire:model="newColumnMapsTo" :label="__('Maps to status')">
                        @foreach (TaskStatus::cases() as $taskStatus)
                            <flux:select.option :value="$taskStatus->value">{{ $taskStatus->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <div class="flex items-end justify-between gap-3">
                        <flux:checkbox wire:model="newColumnIsCompleted" :label="__('Marks tasks complete')" />

                        <flux:button type="submit" variant="primary" icon="plus">{{ __('Add column') }}</flux:button>
                    </div>
                </form>
            @endcan

            <ul role="list" class="space-y-2">
                @foreach ($this->columns as $column)
                    <li wire:key="board-column-edit-{{ $column->id }}" class="rounded-2xl border border-zinc-200/80 bg-white p-3 dark:border-white/10 dark:bg-zinc-900">
                        @if ($editingColumnId === $column->id)
                            <form wire:submit="saveColumn" class="grid gap-3 sm:grid-cols-2">
                                <flux:input wire:model="editingColumnName" :label="__('Column name')" required />

                                <flux:select wire:model="editingColumnColor" :label="__('Colour')">
                                    @foreach (['zinc' => 'Zinc', 'blue' => 'Blue', 'amber' => 'Amber', 'green' => 'Green', 'purple' => 'Purple', 'red' => 'Red'] as $value => $label)
                                        <flux:select.option :value="$value">{{ __($label) }}</flux:select.option>
                                    @endforeach
                                </flux:select>

                                <flux:select wire:model="editingColumnMapsTo" :label="__('Maps to status')">
                                    @foreach (TaskStatus::cases() as $taskStatus)
                                        <flux:select.option :value="$taskStatus->value">{{ $taskStatus->label() }}</flux:select.option>
                                    @endforeach
                                </flux:select>

                                <div class="flex items-end justify-between gap-3">
                                    <flux:checkbox wire:model="editingColumnIsCompleted" :label="__('Marks tasks complete')" />

                                    <div class="flex items-center gap-2">
                                        <flux:button type="button" variant="ghost" size="sm" wire:click="cancelEditingColumn">{{ __('Cancel') }}</flux:button>
                                        <flux:button type="submit" variant="primary" size="sm">{{ __('Save') }}</flux:button>
                                    </div>
                                </div>
                            </form>
                        @else
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="flex min-w-0 items-center gap-3">
                                    <span @class([
                                        'size-2.5 rounded-full',
                                        'bg-zinc-400' => $column->color === 'zinc',
                                        'bg-blue-400' => $column->color === 'blue',
                                        'bg-amber-400' => $column->color === 'amber',
                                        'bg-emerald-400' => $column->color === 'green',
                                        'bg-purple-400' => $column->color === 'purple',
                                        'bg-red-400' => $column->color === 'red',
                                    ])></span>

                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-zinc-900 dark:text-white">{{ $column->name }}</p>
                                        <p class="text-xs text-zinc-400 dark:text-zinc-500">
                                            {{ $column->maps_to->label() }} &middot; {{ trans_choice(':count task|:count tasks', $column->tasks_count) }}
                                            @if ($column->is_completed)
                                                &middot; {{ __('Completes tasks') }}
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                @can('manageColumns', $board)
                                    <div class="flex items-center gap-1">
                                        <flux:button variant="ghost" size="xs" icon="arrow-up" wire:click="moveColumn({{ $column->id }}, 'up')" :tooltip="__('Move up')" />
                                        <flux:button variant="ghost" size="xs" icon="arrow-down" wire:click="moveColumn({{ $column->id }}, 'down')" :tooltip="__('Move down')" />
                                        <flux:button variant="ghost" size="xs" icon="pencil" wire:click="startEditingColumn({{ $column->id }})">{{ __('Edit') }}</flux:button>
                                        <flux:button
                                            variant="ghost"
                                            size="xs"
                                            icon="trash"
                                            class="text-red-600! dark:text-red-400!"
                                            wire:click="deleteColumn({{ $column->id }})"
                                            wire:confirm="{{ __('Delete this column?') }}"
                                        />
                                    </div>
                                @endcan
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    <section class="tf-panel">
        <div class="tf-panel-header">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile size-9">
                    <flux:icon name="users" variant="micro" class="size-4.5" />
                </span>
                <div>
                    <flux:heading size="sm" level="2">{{ __('Members') }}</flux:heading>
                    <flux:text class="text-sm">{{ trans_choice(':count member|:count members', $this->members->count()) }}</flux:text>
                </div>
            </div>
        </div>

        <div class="tf-panel-body space-y-4">
            @can('manageMembers', $board)
                <form wire:submit="addMember" class="grid gap-2 rounded-2xl border border-dashed border-brand-200 bg-brand-50/40 p-3 sm:grid-cols-[1fr_auto_auto] dark:border-brand-500/20 dark:bg-brand-500/5">
                    <flux:select wire:model="member_id" :label="__('Member')" required>
                        <flux:select.option value="">{{ __('Select a person') }}</flux:select.option>
                        @foreach ($this->availableUsers as $user)
                            <flux:select.option :value="$user->id">{{ $user->name }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:select wire:model="member_role" :label="__('Role')" required>
                        @foreach (MemberRole::cases() as $role)
                            <flux:select.option :value="$role->value">{{ $role->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <div class="flex items-end">
                        <flux:button type="submit" variant="primary" icon="user-plus">{{ __('Add') }}</flux:button>
                    </div>
                </form>
            @endcan

            <ul role="list" class="divide-y divide-zinc-100 dark:divide-white/5">
                @foreach ($this->members as $member)
                    <li wire:key="board-member-{{ $member->id }}" class="flex items-center gap-3 py-3">
                        <flux:avatar :initials="$member->initials()" size="sm" />

                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-zinc-900 dark:text-white">{{ $member->name }}</p>
                            <p class="truncate text-xs text-zinc-400 dark:text-zinc-500">{{ $member->email }}</p>
                        </div>

                        @can('manageMembers', $board)
                            <flux:select
                                :value="$member->pivot->role"
                                wire:change="updateMemberRole({{ $member->id }}, $event.target.value)"
                                class="max-w-32"
                            >
                                @foreach (MemberRole::cases() as $role)
                                    <flux:select.option :value="$role->value">{{ $role->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>

                            <flux:button
                                variant="ghost"
                                size="xs"
                                icon="trash"
                                class="text-red-600! dark:text-red-400!"
                                wire:click="removeMember({{ $member->id }})"
                                wire:confirm="{{ __('Remove :name from this board?', ['name' => $member->name]) }}"
                            />
                        @else
                            <flux:badge color="zinc" size="sm">{{ MemberRole::tryFrom($member->pivot->role)?->label() }}</flux:badge>
                        @endcan
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    @can('delete', $board)
        <section class="tf-danger-zone">
            <div class="flex items-start gap-3">
                <span class="tf-icon-tile-red">
                    <flux:icon name="exclamation-triangle" variant="micro" class="size-5" />
                </span>
                <div>
                    <flux:heading size="lg" level="2">{{ __('Danger Zone') }}</flux:heading>
                    <flux:text class="mt-1">
                        {{ __('Deleting this board keeps its tasks in the project, but removes the board, columns and discussion.') }}
                    </flux:text>
                </div>
            </div>

            <div class="mt-4">
                <flux:modal.trigger name="confirm-board-deletion">
                    <flux:button variant="danger" icon="trash">{{ __('Delete Board') }}</flux:button>
                </flux:modal.trigger>
            </div>
        </section>

        <flux:modal name="confirm-board-deletion" focusable class="max-w-lg">
            <form wire:submit="deleteBoard" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Delete board') }}</flux:heading>
                    <flux:subheading>
                        {{ __('Are you sure you want to delete :name? This action cannot be undone.', ['name' => $board->name]) }}
                    </flux:subheading>
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>

                    <flux:button variant="danger" type="submit">{{ __('Delete Board') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</div>
