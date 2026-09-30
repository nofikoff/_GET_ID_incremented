<?php

namespace App\Domain\Sequence\Exceptions;

use App\Domain\Project\ProjectKey;

final class InactiveProject extends DomainRejection
{
    public static function forKey(ProjectKey $key): self
    {
        return new self(
            "Project \"{$key}\" is retired: no new numbers are issued for it. An administrator can reactivate it.",
            ['project_key' => $key->value],
        );
    }

    public function errorCode(): string
    {
        return 'project_inactive';
    }
}
