<?php

namespace App\Models;

use Database\Factories\TutorialProgressFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $tutorial_id
 * @property int $current_step
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $dismissed_at
 * @property Carbon|null $last_seen_at
 * @property-read User $user
 * @property-read Tutorial $tutorial
 */
#[Fillable([
    'user_id',
    'tutorial_id',
    'current_step',
    'started_at',
    'completed_at',
    'dismissed_at',
    'last_seen_at',
])]
class TutorialProgress extends Model
{
    /** @use HasFactory<TutorialProgressFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'current_step' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'dismissed_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * Get the user who owns the progress.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the tutorial the progress belongs to.
     *
     * @return BelongsTo<Tutorial, $this>
     */
    public function tutorial(): BelongsTo
    {
        return $this->belongsTo(Tutorial::class);
    }

    /**
     * Scope the query to completed progress.
     *
     * @param  Builder<TutorialProgress>  $query
     * @return Builder<TutorialProgress>
     */
    public function scopeCompleted(Builder $query): Builder
    {
        return $query->whereNotNull('completed_at');
    }

    /**
     * Scope the query to incomplete progress.
     *
     * @param  Builder<TutorialProgress>  $query
     * @return Builder<TutorialProgress>
     */
    public function scopeIncomplete(Builder $query): Builder
    {
        return $query->whereNull('completed_at');
    }

    /**
     * Determine whether the tutorial was completed.
     */
    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }
}
