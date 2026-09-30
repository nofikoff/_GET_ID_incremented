<?php

namespace App\Domain\Sequence\Exceptions;

use App\Domain\Project\ProjectKey;

final class UnknownProject extends DomainRejection
{
    public static function forKey(ProjectKey $key): self
    {
        return new self(
            "Project \"{$key}\" is not registered. Register it: the register_project MCP tool or POST /api/v1/projects/register.",
            ['project_key' => $key->value],
        );
    }

    public function errorCode(): string
    {
        return 'project_not_registered';
    }
}
