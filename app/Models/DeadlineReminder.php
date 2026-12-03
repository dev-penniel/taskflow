<?php

namespace App\Models;

use Database\Factories\DeadlineReminderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $remindable_type
 * @property int $remindable_id
 * @property string $kind
 * @property Carbon $due_date
 * @property Carbon|null $sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model $remindable
 */
#[Fillable(['remindable_type', 'remindable_id', 'kind', 'due_date', 'sent_at'])]
class DeadlineReminder extends Model
{
    /** @use HasFactory<DeadlineReminderFactory> */
    use HasFactory;

    public const KIND_UPCOMING = 'upcoming';

    public const KIND_DUE = 'due';

    public const KIND_OVERDUE = 'overdue';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * Get the parent remindable model.
     *
     * @return MorphTo<Model, $this>
     */
    public function remindable(): MorphTo
    {
        return $this->morphTo();
    }
}
