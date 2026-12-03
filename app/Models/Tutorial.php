<?php

namespace App\Models;

use App\Support\Audience;
use Database\Factories\TutorialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string|null $description
 * @property string|null $icon
 * @property array<string, array<int, string>>|null $audiences
 * @property bool $is_active
 * @property bool $auto_introduce
 * @property int $position
 * @property int|null $estimated_minutes
 * @property-read Collection<int, TutorialStep> $steps
 * @property-read Collection<int, TutorialProgress> $progress
 */
#[Fillable([
    'title',
    'slug',
    'description',
    'icon',
    'audiences',
    'is_active',
    'auto_introduce',
    'position',
    'estimated_minutes',
])]
class Tutorial extends Model
{
    /** @use HasFactory<TutorialFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audiences' => 'array',
            'is_active' => 'boolean',
            'auto_introduce' => 'boolean',
            'position' => 'integer',
            'estimated_minutes' => 'integer',
        ];
    }

    /**
     * Generate a unique slug for the tutorial.
     */
    protected static function booted(): void
    {
        static::creating(function (Tutorial $tutorial): void {
            if (blank($tutorial->slug)) {
                $tutorial->slug = static::uniqueSlug($tutorial->title);
            }
        });
    }

    /**
     * Get the tutorial steps in order.
     *
     * @return HasMany<TutorialStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(TutorialStep::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Get the progress records for the tutorial.
     *
     * @return HasMany<TutorialProgress, $this>
     */
    public function progress(): HasMany
    {
        return $this->hasMany(TutorialProgress::class);
    }

    /**
     * Scope the query to active tutorials.
     *
     * @param  Builder<Tutorial>  $query
     * @return Builder<Tutorial>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Determine whether the tutorial is available to the user.
     */
    public function isAvailableTo(User $user): bool
    {
        return $this->is_active && Audience::matches($this->audiences, $user);
    }

    /**
     * Get the tutorial steps visible to the user.
     *
     * @return Collection<int, TutorialStep>
     */
    public function visibleStepsFor(User $user)
    {
        return $this->steps
            ->filter(fn (TutorialStep $step) => $step->isVisibleTo($user))
            ->values();
    }

    /**
     * Get the progress record for a user.
     */
    public function progressFor(User $user): ?TutorialProgress
    {
        return $this->progress()->where('user_id', $user->id)->first();
    }

    /**
     * Determine whether the user has completed the tutorial.
     */
    public function isCompletedBy(User $user): bool
    {
        return $this->progressFor($user)?->completed_at !== null;
    }

    /**
     * Determine whether the user has dismissed the tutorial.
     */
    public function isDismissedBy(User $user): bool
    {
        return $this->progressFor($user)?->dismissed_at !== null;
    }

    /**
     * Get the route that best introduces the tutorial.
     */
    public function startRouteName(?User $user = null): string
    {
        $steps = $user !== null ? $this->visibleStepsFor($user) : $this->steps;
        $routeName = $steps->first()?->route_pattern;

        return $routeName !== null && Route::has($routeName)
            ? $routeName
            : 'dashboard';
    }

    /**
     * Get a human-readable summary of the tutorial audience.
     */
    public function audienceSummary(): string
    {
        return Audience::summary($this->audiences);
    }

    /**
     * Get the route key for the model.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Build a unique slug.
     */
    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'tutorial';
        $slug = $base;
        $suffix = 2;

        while (static::query()->where('slug', $slug)->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
