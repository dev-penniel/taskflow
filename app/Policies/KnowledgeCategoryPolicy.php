<?php

namespace App\Policies;

use App\Models\KnowledgeCategory;
use App\Models\User;
use App\Support\LearningSettings;

class KnowledgeCategoryPolicy
{
    /**
     * Determine whether the user can browse categories.
     */
    public function viewAny(User $user): bool
    {
        return LearningSettings::knowledgeBaseEnabled() || $user->can('manage-learning');
    }

    /**
     * Determine whether the user can view the category.
     */
    public function view(User $user, KnowledgeCategory $category): bool
    {
        return $user->can('manage-learning')
            || (LearningSettings::knowledgeBaseEnabled() && $category->is_active);
    }

    /**
     * Determine whether the user can create categories.
     */
    public function create(User $user): bool
    {
        return $user->can('manage-learning');
    }

    /**
     * Determine whether the user can update the category.
     */
    public function update(User $user, KnowledgeCategory $category): bool
    {
        return $user->can('manage-learning');
    }

    /**
     * Determine whether the user can delete the category.
     */
    public function delete(User $user, KnowledgeCategory $category): bool
    {
        return $user->can('manage-learning');
    }
}
