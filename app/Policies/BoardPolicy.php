<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Board;
use App\Models\User;

class BoardPolicy
{
    /**
     * Determine whether the user can view the board list.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin()
            || $user->accessibleBusinesses()->exists()
            || $user->hasPermission(Permission::CreateBoards);
    }

    /**
     * Determine whether the user can view the board.
     */
    public function view(User $user, Board $board): bool
    {
        return $board->isVisibleTo($user);
    }

    /**
     * Determine whether the user can create boards.
     */
    public function create(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->hasPermission(Permission::CreateBoards) && $user->accessibleBusinesses()->exists()) {
            return true;
        }

        return $user->accessibleBusinesses()
            ->whereHas('members', fn ($query) => $query
                ->whereKey($user->id)
                ->whereIn('business_user.role', ['business_admin', 'project_manager']))
            ->exists();
    }

    /**
     * Determine whether the user can update the board.
     */
    public function update(User $user, Board $board): bool
    {
        return $board->isManageableBy($user)
            || ($user->hasPermission(Permission::ManageBoards) && $board->isVisibleTo($user));
    }

    /**
     * Determine whether the user can delete the board.
     */
    public function delete(User $user, Board $board): bool
    {
        return $this->update($user, $board);
    }

    /**
     * Determine whether the user can archive the board.
     */
    public function archive(User $user, Board $board): bool
    {
        return $this->update($user, $board);
    }

    /**
     * Determine whether the user can complete the board.
     */
    public function complete(User $user, Board $board): bool
    {
        return $this->update($user, $board);
    }

    /**
     * Determine whether the user can manage board members.
     */
    public function manageMembers(User $user, Board $board): bool
    {
        return $this->update($user, $board);
    }

    /**
     * Determine whether the user can manage board workflow columns.
     */
    public function manageColumns(User $user, Board $board): bool
    {
        return $this->update($user, $board);
    }

    /**
     * Determine whether the user can comment on the board.
     */
    public function comment(User $user, Board $board): bool
    {
        return $board->canContribute($user)
            || ($user->hasPermission(Permission::Comment) && $board->isVisibleTo($user));
    }

    /**
     * Determine whether the user can upload files to the board.
     */
    public function upload(User $user, Board $board): bool
    {
        return $board->canContribute($user)
            || ($user->hasPermission(Permission::UploadAttachments) && $board->isVisibleTo($user));
    }
}
