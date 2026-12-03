<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    /**
     * Determine whether the user can view the project list.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin()
            || $user->accessibleBusinesses()->exists()
            || $user->hasPermission(Permission::CreateProjects);
    }

    /**
     * Determine whether the user can view the project.
     */
    public function view(User $user, Project $project): bool
    {
        return $project->isVisibleTo($user);
    }

    /**
     * Determine whether the user can create projects.
     */
    public function create(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->hasPermission(Permission::CreateProjects) && $user->accessibleBusinesses()->exists()) {
            return true;
        }

        return $user->accessibleBusinesses()
            ->whereHas('members', fn ($query) => $query
                ->whereKey($user->id)
                ->whereIn('business_user.role', ['business_admin', 'project_manager']))
            ->exists();
    }

    /**
     * Determine whether the user can update the project.
     */
    public function update(User $user, Project $project): bool
    {
        return $project->isManageableBy($user)
            || ($user->hasPermission(Permission::ManageProjects) && $project->isVisibleTo($user));
    }

    /**
     * Determine whether the user can delete the project.
     */
    public function delete(User $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    /**
     * Determine whether the user can archive the project.
     */
    public function archive(User $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    /**
     * Determine whether the user can manage project members.
     */
    public function manageMembers(User $user, Project $project): bool
    {
        return $this->update($user, $project);
    }
}
