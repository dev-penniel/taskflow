<?php

namespace App\Models;

use App\Support\Audience;
use Database\Factories\TutorialStepFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tutorial_id
 * @property string $title
 * @property string $body
 * @property string|null $target_selector
 * @property string|null $route_pattern
 * @property array<string, array<int, string>>|null $audiences
 * @property string $placement
 * @property int $position
 * @property-read Tutorial $tutorial
 */
#[Fillable(['tutorial_id', 'title', 'body', 'target_selector', 'route_pattern', 'audiences', 'placement', 'position'])]
class TutorialStep extends Model
{
    /** @use HasFactory<TutorialStepFactory> */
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
            'position' => 'integer',
        ];
    }

    /**
     * Determine whether the step is shown to the user.
     */
    public function isVisibleTo(User $user): bool
    {
        return Audience::matches($this->audiences, $user);
    }

    /**
     * Get the tutorial the step belongs to.
     *
     * @return BelongsTo<Tutorial, $this>
     */
    public function tutorial(): BelongsTo
    {
        return $this->belongsTo(Tutorial::class);
    }
}
