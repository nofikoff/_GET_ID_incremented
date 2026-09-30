<?php

namespace App\Actions;

use DomainException;

/**
 * A Google identity the service does not admit. The message is shown on the sign-in page as is.
 */
final class SignInRefused extends DomainException
{
    public static function outsideDomain(string $domain): self
    {
        return new self("Sign-in is open only to verified @{$domain} addresses.");
    }

    public static function deactivated(): self
    {
        return new self('This account has been deactivated. If this is a mistake, contact a get-id administrator.');
    }
}
