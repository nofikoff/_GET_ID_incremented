<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

/**
 * No delete ability: projects are retired by is_active, never removed (FR-016).
 */
class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    // Any token registers its repository; everything after registration stays with create/update (ADR-005).
    public function register(User $user): bool
    {
        return true;
    }

    public function update(User $user, Project $project): bool
    {
        return $user->isAdmin();
    }

    // The creator alone, administrator or not: privacy hides the project from every other administrator (ADR-006).
    public function setPrivacy(User $user, Project $project): bool
    {
        return $project->created_by === $user->getKey();
    }
}
