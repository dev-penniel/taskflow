<?php

namespace App\Policies;

use App\Models\Board;
use App\Models\Comment;
use App\Models\Task;
use App\Models\User;

class CommentPolicy
{
    /**
     * Determine whether the user can view the comment.
     */
    public function view(User $user, Comment $comment): bool
    {
        return match (true) {
            $comment->commentable instanceof Board => $comment->commentable->isVisibleTo($user),
            $comment->commentable instanceof Task => $comment->commentable->isVisibleTo($user),
            default => $user->isAdmin(),
        };
    }

    /**
     * Determine whether the user can update the comment.
     */
    public function update(User $user, Comment $comment): bool
    {
        return $comment->canBeEditedBy($user);
    }

    /**
     * Determine whether the user can delete the comment.
     */
    public function delete(User $user, Comment $comment): bool
    {
        return $comment->canBeDeletedBy($user);
    }
}
