<?php

namespace App\Models;

use Database\Factories\AttachmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property int $user_id
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string|null $mime_type
 * @property int $size
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model $attachable
 * @property-read User $user
 */
#[Fillable(['attachable_type', 'attachable_id', 'user_id', 'disk', 'path', 'original_name', 'mime_type', 'size'])]
class Attachment extends Model
{
    /** @use HasFactory<AttachmentFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    /**
     * Get the parent attachable model.
     *
     * @return MorphTo<Model, $this>
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the user who uploaded the file.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Determine whether the file is an image.
     */
    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    /**
     * Get the file extension in uppercase.
     */
    public function extension(): string
    {
        return Str::upper(pathinfo($this->original_name, PATHINFO_EXTENSION) ?: 'FILE');
    }

    /**
     * Get the file size formatted for humans.
     */
    public function humanSize(): string
    {
        return Number::fileSize($this->size, precision: 1);
    }

    /**
     * Get the authorised download URL.
     */
    public function downloadUrl(): string
    {
        return route('attachments.download', $this);
    }

    /**
     * Get the authorised inline preview URL.
     */
    public function previewUrl(): string
    {
        return route('attachments.preview', $this);
    }

    /**
     * Determine whether the user may view or download the file.
     */
    public function canBeViewedBy(User $user): bool
    {
        if ($user->isAdmin() || $this->user_id === $user->id) {
            return true;
        }

        return match (true) {
            $this->attachable instanceof Board => $this->attachable->isVisibleTo($user),
            $this->attachable instanceof Task => $this->attachable->isVisibleTo($user),
            default => false,
        };
    }

    /**
     * Determine whether the user may delete the file.
     */
    public function canBeDeletedBy(User $user): bool
    {
        if ($user->isAdmin() || $this->user_id === $user->id) {
            return true;
        }

        return match (true) {
            $this->attachable instanceof Board => $this->attachable->isManageableBy($user),
            $this->attachable instanceof Task => $this->attachable->isManageableBy($user),
            default => false,
        };
    }
}
