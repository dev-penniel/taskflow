<?php

namespace App\Policies;

use App\Models\KnowledgeArticle;
use App\Models\User;
use App\Support\LearningSettings;

class KnowledgeArticlePolicy
{
    /**
     * Determine whether the user can browse the knowledge base.
     */
    public function viewAny(User $user): bool
    {
        return LearningSettings::knowledgeBaseEnabled() || $user->can('manage-learning');
    }

    /**
     * Determine whether the user can view the article.
     */
    public function view(User $user, KnowledgeArticle $article): bool
    {
        if ($user->can('manage-learning')) {
            return true;
        }

        return LearningSettings::knowledgeBaseEnabled()
            && $article->isVisibleTo($user);
    }

    /**
     * Determine whether the user can create articles.
     */
    public function create(User $user): bool
    {
        return $user->can('manage-learning');
    }

    /**
     * Determine whether the user can update the article.
     */
    public function update(User $user, KnowledgeArticle $article): bool
    {
        return $user->can('manage-learning');
    }

    /**
     * Determine whether the user can delete the article.
     */
    public function delete(User $user, KnowledgeArticle $article): bool
    {
        return $user->can('manage-learning');
    }

    /**
     * Determine whether the user can publish or unpublish the article.
     */
    public function publish(User $user, KnowledgeArticle $article): bool
    {
        return $user->can('manage-learning');
    }
}
