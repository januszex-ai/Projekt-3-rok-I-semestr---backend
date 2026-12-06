<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Google sign-in cannot continue; `reason` is the code sent to the SPA (`?status=error&reason=...`).
 */
class GoogleSignInException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("Google sign-in failed: {$reason}");
    }
}
