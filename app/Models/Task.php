<?php

namespace App\Models;

use App\Concerns\HasCollaboration;
use App\Enums\MemberRole;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $business_id
 * @property int $project_id
 * @property int|null $board_id
 * @property int|null $board_column_id
 * @property string $title
 * @property string|null $description
 * @property int|null $assigned_user_id
 * @property TaskStatus $status
 * @property TaskPriority $priority
 * @property Carbon|null $start_date
 * @property Carbon|null $due_date
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Business|null $business
 * @property-read Project $project
 * @property-read Board|null $board
 * @property-read BoardColumn|null $column
 * @property-read User|null $assignedUser
 * @property-read Collection<int, User> $assignees
 */
#[Fillable([
    'business_id',
    'title',
    'description',
    'project_id',
    'board_id',
    'board_column_id',
    'assigned_user_id',
    'status',
    'priority',
    'start_date',
    'due_date',
    'completed_at',
])]
class Task extends Model
{
    use HasCollaboration, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'start_date' => 'date',
            'due_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Keep the business and project references aligned with the board.
     */
    protected static function booted(): void
    {
        static::saving(function (Task $task): void {
            if ($task->board_column_id !== null) {
                $column = BoardColumn::query()->with('board')->find($task->board_column_id);

                if ($column !== null) {
                    $task->board_id = $column->board_id;
                    $task->project_id = $column->board->project_id;
                    $task->business_id = $column->board->business_id;
                }
            }

            if ($task->board_id !== null) {
                $board = Board::query()->find($task->board_id);

                if ($board !== null) {
                    $task->project_id = $board->project_id;
                    $task->business_id = $board->business_id;
                }
            }

            if ($task->business_id === null && $task->project_id !== null) {
                $task->business_id = Project::query()->whereKey($task->project_id)->value('business_id');
            }
        });
    }

    /**
     * Get the business the task belongs to.
     *
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the project the task belongs to.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Get the board the task belongs to.
     *
     * @return BelongsTo<Board, $this>
     */
    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    /**
     * Get the board column the task is in.
     *
     * @return BelongsTo<BoardColumn, $this>
     */
    public function column(): BelongsTo
    {
        return $this->belongsTo(BoardColumn::class, 'board_column_id');
    }

    /**
     * Get the user the task is primarily assigned to.
     *
     * @return BelongsTo<User, $this>
     */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /**
     * Get every user assigned to the task.
     *
     * @return BelongsToMany<User, $this>
     */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * Sync the task's assignees and keep the primary assignee in step.
     *
     * @param  array<int, int>  $userIds
     */
    public function syncAssignees(array $userIds): void
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));

        $this->assignees()->sync($userIds);
        $this->forceFill(['assigned_user_id' => $userIds[0] ?? null])->save();
    }

    /**
     * Scope the query to tasks assigned to the given user.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeAssignedTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $query) use ($user): void {
            $query->where('assigned_user_id', $user->id)
                ->orWhereHas('assignees', fn (Builder $assignees) => $assignees->whereKey($user->id));
        });
    }

    /**
     * Scope the query to tasks the user may access.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user): void {
            $query->where('assigned_user_id', $user->id)
                ->orWhereHas('assignees', fn (Builder $assignees) => $assignees->whereKey($user->id))
                ->orWhereHas('board', fn (Builder $board) => $board->visibleTo($user))
                ->orWhereHas('project', fn (Builder $project) => $project->visibleTo($user));
        });
    }

    /**
     * Scope the query to overdue tasks.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', today())
            ->where('status', '!=', TaskStatus::Completed->value);
    }

    /**
     * Scope the query to tasks with a due date in the coming days.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeDueSoon(Builder $query, int $days = 3): Builder
    {
        return $query
            ->whereNotNull('due_date')
            ->whereDate('due_date', '>=', today())
            ->whereDate('due_date', '<=', today()->addDays($days))
            ->where('status', '!=', TaskStatus::Completed->value);
    }

    /**
     * Determine whether the user may view the task.
     */
    public function isVisibleTo(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($this->isAssignedTo($user)) {
            return true;
        }

        if ($this->board !== null) {
            return $this->board->isVisibleTo($user);
        }

        return $this->project->isVisibleTo($user);
    }

    /**
     * Determine whether the task is assigned to the user.
     */
    public function isAssignedTo(User $user): bool
    {
        return $this->assigned_user_id === $user->id
            || $this->assignees()->whereKey($user->id)->exists();
    }

    /**
     * Resolve the user's effective role on the task.
     */
    public function effectiveRoleFor(User $user): ?MemberRole
    {
        if ($user->isAdmin()) {
            return MemberRole::Manager;
        }

        $roles = [];

        if ($this->isAssignedTo($user)) {
            $roles[] = MemberRole::Member;
        }

        $subjectRole = $this->board?->effectiveRoleFor($user)
            ?? $this->project->effectiveRoleFor($user);

        if ($subjectRole !== null) {
            $roles[] = $subjectRole;
        }

        if ($roles === []) {
            return null;
        }

        usort($roles, fn (MemberRole $a, MemberRole $b) => $b->level() <=> $a->level());

        return $roles[0];
    }

    /**
     * Determine whether the user may manage the task.
     */
    public function isManageableBy(User $user): bool
    {
        return $this->effectiveRoleFor($user)?->canManage() === true;
    }

    /**
     * Determine whether the user may comment on or upload to the task.
     */
    public function canContribute(User $user): bool
    {
        return $this->effectiveRoleFor($user)?->canContribute() === true;
    }

    /**
     * Determine whether the user may change the task status.
     */
    public function isStatusUpdatableBy(User $user): bool
    {
        return $user->isAdmin()
            || $this->isAssignedTo($user)
            || $this->canContribute($user);
    }

    /**
     * Determine whether the task is overdue.
     */
    public function isOverdue(): bool
    {
        return $this->due_date !== null
            && ! $this->status->isCompleted()
            && $this->due_date->lt(today());
    }

    /**
     * Determine whether the task is due soon.
     */
    public function isDueSoon(int $days = 3): bool
    {
        return $this->due_date !== null
            && ! $this->status->isCompleted()
            && $this->due_date->betweenIncluded(today(), today()->addDays($days));
    }

    /**
     * Get the users who should receive task notifications.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public function notificationRecipients(): \Illuminate\Support\Collection
    {
        $recipients = $this->assignees()->where('users.is_active', true)->get();

        if ($this->assignedUser !== null && $this->assignedUser->is_active) {
            $recipients->push($this->assignedUser);
        }

        if ($this->board !== null) {
            $recipients = $recipients->merge($this->board->notificationRecipients());
        }

        return $recipients->unique('id')->values();
    }
}
