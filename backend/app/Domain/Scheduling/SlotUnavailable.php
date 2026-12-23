<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Domain\Scheduling;

use App\Domain\DomainException;

final class SlotUnavailable extends DomainException
{
    public function __construct()
    {
        parent::__construct('slot_unavailable', 'Ese horario ya no está disponible.', 409);
    }
}
