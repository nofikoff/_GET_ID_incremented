<?php

namespace App\Domain\Sequence\Exceptions;

final class EmptyDocumentName extends DomainRejection
{
    public static function from(string $name): self
    {
        return new self(sprintf('The document name "%s" is empty after normalization: it has neither letters nor digits.', $name));
    }

    public function errorCode(): string
    {
        return 'name_empty_after_normalization';
    }
}
