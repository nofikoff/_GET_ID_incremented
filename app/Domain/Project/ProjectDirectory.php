<?php

namespace App\Domain\Project;

use App\Domain\Sequence\Exceptions\PrivateProject;
use App\Models\Project;
use App\Models\User;

/**
 * How every token surface finds a project by key, so none of them can answer about another user's private
 * project (ADR-006). The check comes before any other, which keeps a retired private project
 * indistinguishable from an active one.
 */
final class ProjectDirectory
{
    /**
     * @return Project|null null when no project is registered under the key
     *
     * @throws PrivateProject
     */
    public function find(ProjectKey $key, ?User $reader): ?Project
    {
        $project = Project::query()->where('key', $key->value)->first();

        if ($project !== null && ! $project->isVisibleTo($reader)) {
            throw PrivateProject::forKey($key);
        }

        return $project;
    }
}
