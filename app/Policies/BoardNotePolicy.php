<?php

namespace App\Policies;

use App\Models\BoardNote;
use App\Models\User;

class BoardNotePolicy
{
    public function update(User $user, BoardNote $boardNote): bool
    {
        return $boardNote->isOwnedBy($user);
    }

    public function delete(User $user, BoardNote $boardNote): bool
    {
        return $boardNote->isOwnedBy($user);
    }
}
