<?php

namespace App\Models;

use App\Enums\BusinessRole;
use App\Enums\BusinessStatus;
use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $logo_path
 * @property BusinessStatus $status
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $creator
 * @property-read Collection<int, User> $members
 * @property-read Collection<int, Project> $projects
 * @property-read Collection<int, Board> $boards
 */
#[Fillable(['name', 'slug', 'description', 'logo_path', 'status', 'created_by'])]
class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BusinessStatus::class,
        ];
    }

    /**
     * Generate a unique slug for the business.
     */
    protected static function booted(): void
    {
        static::creating(function (Business $business): void {
            if (filled($business->slug)) {
                return;
            }

            $base = Str::slug($business->name) ?: 'business';
            $slug = $base;
            $suffix = 2;

            while (static::query()->where('slug', $slug)->exists()) {
                $slug = $base.'-'.$suffix++;
            }

            $business->slug = $slug;
        });

        static::deleting(function (Business $business): void {
            $business->projects()->get()->each->delete();
        });
    }

    /**
     * Get the user who created the business.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the business members.
     *
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot(['role', 'is_active'])
            ->withTimestamps();
    }

    /**
     * Get the projects in the business.
     *
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * Get the boards in the business.
     *
     * @return HasMany<Board, $this>
     */
    public function boards(): HasMany
    {
        return $this->hasMany(Board::class);
    }

    /**
     * Get the tasks in the business.
     *
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * Scope the query to businesses the user may access.
     *
     * @param  Builder<Business>  $query
     * @return Builder<Business>
     */
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query
            ->where('status', BusinessStatus::Active->value)
            ->whereHas('members', fn (Builder $members) => $members
                ->whereKey($user->id)
                ->where('business_user.is_active', true));
    }

    /**
     * Determine whether the user may access the business.
     */
    public function isAccessibleBy(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $this->status->isActive()) {
            return false;
        }

        return $this->members()
            ->whereKey($user->id)
            ->where('business_user.is_active', true)
            ->exists();
    }

    /**
     * Get the user's role inside the business.
     */
    public function roleFor(User $user): ?BusinessRole
    {
        if ($user->isAdmin()) {
            return BusinessRole::BusinessAdmin;
        }

        $member = $this->members()
            ->whereKey($user->id)
            ->where('business_user.is_active', true)
            ->first();

        return $member?->pivot?->role !== null
            ? BusinessRole::tryFrom($member->pivot->role)
            : null;
    }

    /**
     * Determine whether the user may manage the business.
     */
    public function isManageableBy(User $user): bool
    {
        return $user->isAdmin() || $this->roleFor($user)?->canManageBusiness() === true;
    }

    /**
     * Determine whether the user may create projects in the business.
     */
    public function canCreateProjects(User $user): bool
    {
        return $user->isAdmin() || $this->roleFor($user)?->canCreateProjects() === true;
    }

    /**
     * Determine whether the user may contribute work in the business.
     */
    public function canContribute(User $user): bool
    {
        return $user->isAdmin() || $this->roleFor($user)?->canContribute() === true;
    }
}
