<?php

namespace App\Models;

use App\Enums\BusinessRole;
use App\Enums\MemberRole;
use App\Enums\ProjectStatus;
use Database\Factories\ProjectFactory;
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
 * @property int|null $business_id
 * @property string $name
 * @property string|null $description
 * @property int $owner_id
 * @property Carbon $start_date
 * @property Carbon $due_date
 * @property ProjectStatus $status
 * @property Carbon|null $archived_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Business|null $business
 * @property-read User $owner
 * @property-read Collection<int, User> $members
 * @property-read Collection<int, Board> $boards
 * @property-read Collection<int, Task> $tasks
 */
#[Fillable(['business_id', 'name', 'description', 'owner_id', 'start_date', 'due_date', 'status', 'archived_at', 'completed_at'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'due_date' => 'date',
            'status' => ProjectStatus::class,
            'archived_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Clean up related work before the project is removed.
     */
    protected static function booted(): void
    {
        static::deleting(function (Project $project): void {
            $project->tasks()->get()->each->delete();
            $project->boards()->get()->each->delete();
        });
    }

    /**
     * Get the business the project belongs to.
     *
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the user that owns the project.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Get the project members.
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
     * Get the boards in the project.
     *
     * @return HasMany<Board, $this>
     */
    public function boards(): HasMany
    {
        return $this->hasMany(Board::class);
    }

    /**
     * Get the tasks for the project.
     *
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * Scope the query to projects the user may access.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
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
                $query->where('owner_id', $user->id)
                    ->orWhereHas('members', fn (Builder $members) => $members->whereKey($user->id))
                    ->orWhereHas('business.members', fn (Builder $members) => $members
                        ->whereKey($user->id)
                        ->whereIn('business_user.role', [
                            BusinessRole::BusinessAdmin->value,
                            BusinessRole::ProjectManager->value,
                        ]))
                    ->orWhereHas('boards.members', fn (Builder $members) => $members->whereKey($user->id));
            });
    }

    /**
     * Scope the query to active projects.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->whereNull('archived_at')
            ->where('status', ProjectStatus::Active->value);
    }

    /**
     * Scope the query to overdue projects.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query
            ->whereNull('archived_at')
            ->whereDate('due_date', '<', today())
            ->where('status', '!=', ProjectStatus::Completed->value);
    }

    /**
     * Determine whether the user may view the project.
     */
    public function isVisibleTo(User $user): bool
    {
        return $this->effectiveRoleFor($user) !== null;
    }

    /**
     * Resolve the user's effective role on the project.
     */
    public function effectiveRoleFor(User $user): ?MemberRole
    {
        if ($user->isAdmin()) {
            return MemberRole::Manager;
        }

        if ($this->business === null || ! $this->business->isAccessibleBy($user)) {
            return null;
        }

        $roles = [];

        $businessRole = $this->business->roleFor($user);

        if ($businessRole?->canCreateProjects()) {
            $roles[] = MemberRole::Manager;
        }

        if ($this->owner_id === $user->id) {
            $roles[] = MemberRole::Manager;
        }

        $projectRole = $this->members()
            ->whereKey($user->id)
            ->first()?->pivot?->role;

        if ($projectRole !== null) {
            $roles[] = MemberRole::tryFrom($projectRole);
        }

        $boardRoles = $this->boards()
            ->with(['members' => fn ($query) => $query->whereKey($user->id)])
            ->get()
            ->map(fn (Board $board) => $board->members->first()?->pivot?->role)
            ->filter()
            ->map(fn (string $role) => MemberRole::tryFrom($role))
            ->all();

        array_push($roles, ...$boardRoles);

        if ($this->tasks()->assignedTo($user)->exists()) {
            $roles[] = MemberRole::Member;
        }

        $roles = array_filter($roles);

        if ($roles === []) {
            return null;
        }

        usort($roles, fn (MemberRole $a, MemberRole $b) => $b->level() <=> $a->level());

        return $roles[0];
    }

    /**
     * Determine whether the user may manage the project.
     */
    public function isManageableBy(User $user): bool
    {
        return $this->effectiveRoleFor($user)?->canManage() === true;
    }

    /**
     * Determine whether the user may contribute to the project.
     */
    public function canContribute(User $user): bool
    {
        return $this->effectiveRoleFor($user)?->canContribute() === true;
    }

    /**
     * Determine whether the project is archived.
     */
    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Determine whether the project is overdue.
     */
    public function isOverdue(): bool
    {
        return $this->due_date !== null
            && ! $this->isArchived()
            && $this->status !== ProjectStatus::Completed
            && $this->due_date->lt(today());
    }

    /**
     * Get the project completion percentage.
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
