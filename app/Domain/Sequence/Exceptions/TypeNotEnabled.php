<?php

namespace App\Domain\Sequence\Exceptions;

use App\Domain\Project\ProjectKey;

final class TypeNotEnabled extends DomainRejection
{
    public static function inProject(ProjectKey $key, string $type): self
    {
        return new self(
            "Type \"{$type}\" is not enabled in project \"{$key}\". Ask an administrator to enable it.",
            ['project_key' => $key->value, 'type' => $type],
        );
    }

    public function errorCode(): string
    {
        return 'type_not_enabled';
    }
}
