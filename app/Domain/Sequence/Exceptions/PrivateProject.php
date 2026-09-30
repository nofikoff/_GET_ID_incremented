<?php

namespace App\Domain\Sequence\Exceptions;

use App\Domain\Project\ProjectKey;

/**
 * Names the key alone — the caller derived it from the origin itself — and nothing else about the project (ADR-006).
 */
final class PrivateProject extends DomainRejection
{
    public static function forKey(ProjectKey $key): self
    {
        return new self(
            "Project \"{$key}\" is private: only its owner can use it. Stop and ask the project owner; do not register the project and do not number the document yourself.",
            ['project_key' => $key->value],
        );
    }

    public function errorCode(): string
    {
        return 'project_private';
    }
}
