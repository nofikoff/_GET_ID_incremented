<?php

namespace App\Domain\Sequence\Exceptions;

final class UnparsableOrigin extends DomainRejection
{
    public static function because(string $origin, string $reason): self
    {
        return new self(sprintf('Repository URL "%s" could not be parsed: %s.', trim($origin), $reason));
    }

    public function errorCode(): string
    {
        return 'origin_unparsable';
    }
}
