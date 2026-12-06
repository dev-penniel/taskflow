<?php

namespace App\Models;

use App\Concerns\HasCollaboration;
use App\Enums\BoardStatus;
use App\Enums\BusinessRole;
use App\Enums\MemberRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $business_id
 * @property int $project_id
 * @property string $name
 * @property string|null $description
 * @property BoardStatus $status
 * @property Carbon|null $due_date
 * @property Carbon|null $completed_at
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Business $business
 * @property-read Project $project
 * @property-read User|null $creator
 * @property-read Collection<int, User> $members
 * @property-read Collection<int, BoardColumn> $columns
 * @property-read Collection<int, Task> $tasks
 * @property-read Collection<int, BoardNote> $notes
 */
#[Fillable(['business_id', 'project_id', 'name', 'description', 'status', 'due_date', 'completed_at', 'created_by'])]
class Board extends Model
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
            'status' => BoardStatus::class,
            'due_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Get the business the board belongs to.
     *
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the project the board belongs to.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Get the user who created the board.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the board members.
     *
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Get the workflow columns for the board.
     *
     * @return HasMany<BoardColumn, $this>
     */
    public function columns(): HasMany
    {
        return $this->hasMany(BoardColumn::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Get the tasks on the board.
     *
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * Get the sticky notes for the board.
     *
     * @return HasMany<BoardNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(BoardNote::class)->latest();
    }

    /**
     * Scope the query to boards the user may access.
     *
     * @param  Builder<Board>  $query
     * @return Builder<Board>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query
            ->whereHas('business', fn (Builder $business) => $business
                ->where('status', 'active')
                ->whereHas('members', fn (Builder $members) => $members
                    ->whereKey($user->id)
                    ->where('business_user.is_active', true)))
            ->where(function (Builder $query) use ($user): void {
                $query->where('created_by', $user->id)
                    ->orWhereHas('members', fn (Builder $members) => $members->whereKey($user->id))
                    ->orWhereHas('project', fn (Builder $project) => $project
                        ->where('owner_id', $user->id)
                        ->orWhereHas('members', fn (Builder $members) => $members->whereKey($user->id))
                        ->orWhereHas('business.members', fn (Builder $members) => $members
                            ->whereKey($user->id)
                            ->whereIn('business_user.role', [
                                BusinessRole::BusinessAdmin->value,
                                BusinessRole::ProjectManager->value,
                            ])));
            });
    }

    /**
     * Scope the query to active boards.
     *
     * @param  Builder<Board>  $query
     * @return Builder<Board>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', BoardStatus::Active->value);
    }

    /**
     * Scope the query to overdue boards.
     *
     * @param  Builder<Board>  $query
     * @return Builder<Board>
     */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', today())
            ->whereNotIn('status', [BoardStatus::Completed->value, BoardStatus::Archived->value]);
    }

    /**
     * Determine whether the user may view the board.
     */
    public function isVisibleTo(User $user): bool
    {
        return $this->effectiveRoleFor($user) !== null;
    }

    /**
     * Resolve the user's effective role on the board.
     */
    public function effectiveRoleFor(User $user): ?MemberRole
    {
        if ($user->isAdmin()) {
            return MemberRole::Manager;
        }

        if (! $this->business->isAccessibleBy($user)) {
            return null;
        }

        $roles = [];

        $businessRole = $this->business->roleFor($user);

        if ($businessRole?->canCreateProjects()) {
            $roles[] = MemberRole::Manager;
        }

        if ($this->created_by === $user->id) {
            $roles[] = MemberRole::Manager;
        }

        if ($this->project->owner_id === $user->id) {
            $roles[] = MemberRole::Manager;
        }

        $projectRole = $this->project->members()
            ->whereKey($user->id)
            ->first()?->pivot?->role;

        if ($projectRole !== null) {
            $roles[] = MemberRole::tryFrom($projectRole);
        }

        $boardRole = $this->members()
            ->whereKey($user->id)
            ->first()?->pivot?->role;

        if ($boardRole !== null) {
            $roles[] = MemberRole::tryFrom($boardRole);
        }

        $roles = array_filter($roles);

        if ($roles === []) {
            return null;
        }

        usort($roles, fn (MemberRole $a, MemberRole $b) => $b->level() <=> $a->level());

        return $roles[0];
    }

    /**
     * Determine whether the user may manage the board.
     */
    public function isManageableBy(User $user): bool
    {
        return $this->effectiveRoleFor($user)?->canManage() === true;
    }

    /**
     * Determine whether the user may contribute to the board.
     */
    public function canContribute(User $user): bool
    {
        return $this->effectiveRoleFor($user)?->canContribute() === true;
    }

    /**
     * Determine whether the board is overdue.
     */
    public function isOverdue(): bool
    {
        return $this->due_date !== null
            && ! $this->status->isCompleted()
            && ! $this->status->isArchived()
            && $this->due_date->lt(today());
    }

    /**
     * Determine whether the board is due soon.
     */
    public function isDueSoon(int $days = 3): bool
    {
        return $this->due_date !== null
            && $this->status->isActive()
            && $this->due_date->betweenIncluded(today(), today()->addDays($days));
    }

    /**
     * Get the users who should receive board notifications.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public function notificationRecipients(): \Illuminate\Support\Collection
    {
        $members = $this->members()->where('users.is_active', true)->get();

        $projectUsers = $this->project->members()->where('users.is_active', true)->get();

        $recipients = $members->merge($projectUsers);

        if ($this->creator !== null) {
            $recipients->push($this->creator);
        }

        if ($this->project->owner !== null) {
            $recipients->push($this->project->owner);
        }

        return $recipients->filter(fn (User $user) => $user->is_active)->unique('id')->values();
    }

    /**
     * Create the default workflow columns for a new board.
     */
    public function createDefaultColumns(): void
    {
        $columns = [
            ['name' => 'To Do', 'slug' => 'to-do', 'color' => 'zinc', 'maps_to' => 'pending', 'is_completed' => false],
            ['name' => 'In Progress', 'slug' => 'in-progress', 'color' => 'blue', 'maps_to' => 'in_progress', 'is_completed' => false],
            ['name' => 'Review', 'slug' => 'review', 'color' => 'amber', 'maps_to' => 'in_progress', 'is_completed' => false],
            ['name' => 'Completed', 'slug' => 'completed', 'color' => 'green', 'maps_to' => 'completed', 'is_completed' => true],
        ];

        foreach ($columns as $position => $column) {
            $this->columns()->create([...$column, 'position' => $position]);
        }
    }

    /**
     * Get the board completion percentage.
     */
    public function progress(): int
    {
        $total = $this->tasks()->count();

        if ($total === 0) {
            return 0;
        }

        return (int) round(($this->tasks()->where('status', 'completed')->count() / $total) * 100);
    }
}
