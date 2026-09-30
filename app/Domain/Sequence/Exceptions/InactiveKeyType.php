<?php

namespace App\Domain\Sequence\Exceptions;

use App\Domain\Project\ProjectKey;

final class InactiveKeyType extends DomainRejection
{
    public static function inProject(ProjectKey $key, string $type): self
    {
        return new self(
            "Type \"{$type}\" is retired: no new numbers of this type are issued in any project. An administrator can reactivate it.",
            ['project_key' => $key->value, 'type' => $type],
        );
    }

    public function errorCode(): string
    {
        return 'type_inactive';
    }
}
