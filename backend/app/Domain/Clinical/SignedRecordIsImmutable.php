<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Domain\Clinical;

use App\Domain\DomainException;

final class SignedRecordIsImmutable extends DomainException
{
    public function __construct()
    {
        parent::__construct('signed_record_is_immutable', 'El registro está firmado y no se puede modificar. Agrega una nota aclaratoria.', 409);
    }
}
