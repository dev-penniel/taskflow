<?php

namespace App\Models;

use Database\Factories\BoardNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $board_id
 * @property int $user_id
 * @property string|null $title
 * @property string $body
 * @property string $color
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Board $board
 * @property-read User $user
 */
#[Fillable(['board_id', 'user_id', 'title', 'body', 'color'])]
class BoardNote extends Model
{
    /** @use HasFactory<BoardNoteFactory> */
    use HasFactory;

    /**
     * @return array<int, string>
     */
    public static function availableColors(): array
    {
        return ['amber', 'mint', 'sky', 'rose', 'violet', 'zinc'];
    }

    /**
     * Get the board that owns the note.
     *
     * @return BelongsTo<Board, $this>
     */
    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    /**
     * Get the user who created the note.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }
}
