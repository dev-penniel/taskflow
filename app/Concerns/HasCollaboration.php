<?php

namespace App\Concerns;

use App\Models\Activity;
use App\Models\Attachment;
use App\Models\Comment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;

trait HasCollaboration
{
    /**
     * Remove collaboration records and stored files when the subject is deleted.
     */
    protected static function bootHasCollaboration(): void
    {
        static::deleting(function (Model $model): void {
            $model->comments()->delete();
            $model->activities()->delete();

            $model->attachments()->get()->each(function (Attachment $attachment): void {
                Storage::disk($attachment->disk)->delete($attachment->path);

                $attachment->delete();
            });
        });
    }

    /**
     * Get the comments posted on the model.
     *
     * @return MorphMany<Comment, $this>
     */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    /**
     * Get the files attached to the model.
     *
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /**
     * Get the activity timeline for the model.
     *
     * @return MorphMany<Activity, $this>
     */
    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject');
    }
}
