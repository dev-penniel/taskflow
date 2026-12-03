<?php

namespace App\Models;

use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $subject_type
 * @property int $subject_id
 * @property int|null $user_id
 * @property string $action
 * @property string $description
 * @property array<string, mixed>|null $meta
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model $subject
 * @property-read User|null $user
 */
#[Fillable(['subject_type', 'subject_id', 'user_id', 'action', 'description', 'meta'])]
class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    /**
     * Get the parent subject model.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the user who performed the activity.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the icon that represents the activity.
     */
    public function icon(): string
    {
        return match ($this->action) {
            'created' => 'plus-circle',
            'updated' => 'pencil-square',
            'status_changed' => 'arrow-path',
            'completed' => 'check-circle',
            'reopened' => 'arrow-uturn-left',
            'priority_changed' => 'flag',
            'deadline_changed' => 'calendar-days',
            'assigned' => 'user-plus',
            'unassigned' => 'user-minus',
            'commented' => 'chat-bubble-left-ellipsis',
            'attachment_uploaded' => 'paper-clip',
            'attachment_deleted' => 'trash',
            'member_added' => 'users',
            'member_removed' => 'user-minus',
            'archived' => 'archive-box',
            default => 'sparkles',
        };
    }

    /**
     * Get the colour used for the activity icon.
     */
    public function color(): string
    {
        return match ($this->action) {
            'completed', 'created' => 'mint',
            'status_changed', 'assigned', 'member_added' => 'brand',
            'priority_changed', 'deadline_changed' => 'amber',
            'attachment_deleted', 'unassigned', 'member_removed' => 'red',
            default => 'zinc',
        };
    }
}
