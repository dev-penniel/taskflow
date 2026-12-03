<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    /**
     * Determine whether the user can view the task list.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin()
            || $user->accessibleBusinesses()->exists()
            || $user->hasPermission(Permission::CreateTasks);
    }

    /**
     * Determine whether the user can view the task.
     */
    public function view(User $user, Task $task): bool
    {
        return $task->isVisibleTo($user);
    }

    /**
     * Determine whether the user can create tasks.
     */
    public function create(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->hasPermission(Permission::CreateTasks) && $user->accessibleBusinesses()->exists()) {
            return true;
        }

        return $user->accessibleBusinesses()
            ->whereHas('members', fn ($query) => $query
                ->whereKey($user->id)
                ->whereIn('business_user.role', ['business_admin', 'project_manager', 'member']))
            ->exists();
    }

    /**
     * Determine whether the user can update the task.
     */
    public function update(User $user, Task $task): bool
    {
        return $task->isManageableBy($user)
            || ($user->hasPermission(Permission::ManageTasks) && $task->isVisibleTo($user));
    }

    /**
     * Determine whether the user can delete the task.
     */
    public function delete(User $user, Task $task): bool
    {
        return $this->update($user, $task);
    }

    /**
     * Determine whether the user can update the task's status.
     */
    public function updateStatus(User $user, Task $task): bool
    {
        return $task->isStatusUpdatableBy($user)
            || ($user->hasPermission(Permission::ManageTasks) && $task->isVisibleTo($user));
    }

    /**
     * Determine whether the user can comment on the task.
     */
    public function comment(User $user, Task $task): bool
    {
        return $task->canContribute($user)
            || ($user->hasPermission(Permission::Comment) && $task->isVisibleTo($user));
    }

    /**
     * Determine whether the user can upload files to the task.
     */
    public function upload(User $user, Task $task): bool
    {
        return $task->canContribute($user)
            || ($user->hasPermission(Permission::UploadAttachments) && $task->isVisibleTo($user));
    }
}
