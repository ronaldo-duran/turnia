<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Domain;

use RuntimeException;

/** Business rule violation with a stable code that API clients can act on. */
class DomainException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
