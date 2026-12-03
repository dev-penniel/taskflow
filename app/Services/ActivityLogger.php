<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ActivityLogger
{
    /**
     * Record a meaningful activity against a subject.
     *
     * @param  array<string, mixed>  $meta
     */
    public function log(Model $subject, ?User $actor, string $action, string $description, array $meta = []): Activity
    {
        return $subject->activities()->create([
            'user_id' => $actor?->id,
            'action' => $action,
            'description' => $description,
            'meta' => $meta === [] ? null : $meta,
        ]);
    }
}
