<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class UserPolicy
{
    /**
     * Determine whether the user can view the user list.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->hasPermission(Permission::ManageUsers);
    }

    /**
     * Determine whether the user can view another user.
     */
    public function view(User $user, User $model): bool
    {
        return $user->isAdmin()
            || $user->is($model)
            || $user->hasPermission(Permission::ManageUsers);
    }

    /**
     * Determine whether the user can create users.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->hasPermission(Permission::ManageUsers);
    }

    /**
     * Determine whether the user can assign granular permissions.
     */
    public function assignPermissions(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Determine whether the user can update another user.
     */
    public function update(User $user, User $model): bool
    {
        if ($model->isAdmin() && ! $user->isAdmin()) {
            return false;
        }

        return $user->isAdmin() || $user->hasPermission(Permission::ManageUsers);
    }

    /**
     * Determine whether the user can delete another user.
     */
    public function delete(User $user, User $model): bool
    {
        if ($user->is($model)) {
            return false;
        }

        if ($model->isAdmin() && ! $user->isAdmin()) {
            return false;
        }

        return $user->isAdmin() || $user->hasPermission(Permission::ManageUsers);
    }
}
