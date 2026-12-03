<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Business;
use App\Models\User;

class BusinessPolicy
{
    /**
     * Determine whether the user can view the business list.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin()
            || $user->accessibleBusinesses()->exists()
            || $user->hasPermission(Permission::ManageBusinesses);
    }

    /**
     * Determine whether the user can view the business.
     */
    public function view(User $user, Business $business): bool
    {
        return $business->isAccessibleBy($user);
    }

    /**
     * Determine whether the user can create businesses.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->hasPermission(Permission::ManageBusinesses);
    }

    /**
     * Determine whether the user can update the business.
     */
    public function update(User $user, Business $business): bool
    {
        return $business->isManageableBy($user)
            || ($user->hasPermission(Permission::ManageBusinesses) && $business->isAccessibleBy($user));
    }

    /**
     * Determine whether the user can delete the business.
     */
    public function delete(User $user, Business $business): bool
    {
        return $user->isAdmin()
            || ($user->hasPermission(Permission::ManageBusinesses) && $business->isAccessibleBy($user));
    }

    /**
     * Determine whether the user can manage business members.
     */
    public function manageMembers(User $user, Business $business): bool
    {
        return $business->isManageableBy($user)
            || ($user->hasPermission(Permission::ManageBusinesses) && $business->isAccessibleBy($user));
    }

    /**
     * Determine whether the user can switch into the business.
     */
    public function switch(User $user, Business $business): bool
    {
        return $business->isAccessibleBy($user)
            && ($business->status->isActive() || $user->isAdmin());
    }
}
