<?php

namespace App\Domain\Project;

use App\Domain\Sequence\Exceptions\InactiveProject;
use App\Domain\Sequence\Exceptions\PrivateProject;
use App\Domain\Sequence\Exceptions\UnknownProject;
use App\Domain\Sequence\Exceptions\UnparsableOrigin;
use App\Models\ProjectKeyType;
use App\Models\User;

/**
 * Answers about the one origin asked for and never about other projects (FR-009); REST and MCP share it.
 */
final class ProjectResolver
{
    public function __construct(private readonly ProjectDirectory $projects) {}

    /**
     * @throws UnparsableOrigin
     * @throws PrivateProject
     */
    public function resolve(string $origin, ?User $reader): ProjectResolution
    {
        $key = ProjectKey::fromOrigin($origin);
        $project = $this->projects->find($key, $reader);

        // The hint is the refusal the client would get from issuance, worded identically.
        if ($project === null) {
            return new ProjectResolution($key->value, false, false, null, [], UnknownProject::forKey($key)->getMessage());
        }

        $types = ProjectKeyType::query()
            ->whereBelongsTo($project)
            ->issuable()
            ->orderByTypeCode()
            ->with('keyType')
            ->get()
            ->map(fn (ProjectKeyType $pair): AvailableKeyType => new AvailableKeyType($pair->keyType->code, $pair->keyType->name, $pair->nextSequence()))
            ->values()
            ->all();

        return new ProjectResolution(
            $project->key,
            true,
            $project->is_active,
            $project->name,
            $types,
            $project->is_active ? null : InactiveProject::forKey($key)->getMessage(),
        );
    }
}
