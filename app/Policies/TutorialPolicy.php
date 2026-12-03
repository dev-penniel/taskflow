<?php

namespace App\Policies;

use App\Models\Tutorial;
use App\Models\User;
use App\Support\LearningSettings;

class TutorialPolicy
{
    /**
     * Determine whether the user can browse tutorials.
     */
    public function viewAny(User $user): bool
    {
        return LearningSettings::tutorialsEnabled() || $user->can('manage-learning');
    }

    /**
     * Determine whether the user can view the tutorial.
     */
    public function view(User $user, Tutorial $tutorial): bool
    {
        if ($user->can('manage-learning')) {
            return true;
        }

        return LearningSettings::tutorialsEnabled()
            && $user->wantsTutorials()
            && $tutorial->isAvailableTo($user);
    }

    /**
     * Determine whether the user can create tutorials.
     */
    public function create(User $user): bool
    {
        return $user->can('manage-learning');
    }

    /**
     * Determine whether the user can update the tutorial.
     */
    public function update(User $user, Tutorial $tutorial): bool
    {
        return $user->can('manage-learning');
    }

    /**
     * Determine whether the user can delete the tutorial.
     */
    public function delete(User $user, Tutorial $tutorial): bool
    {
        return $user->can('manage-learning');
    }

    /**
     * Determine whether the user can preview the tutorial.
     */
    public function preview(User $user, Tutorial $tutorial): bool
    {
        return $user->can('manage-learning');
    }

    /**
     * Determine whether the user can reset tutorial progress.
     */
    public function resetProgress(User $user, Tutorial $tutorial): bool
    {
        return $user->can('manage-learning');
    }
}
