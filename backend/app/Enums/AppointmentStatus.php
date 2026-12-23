<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Enums;

enum AppointmentStatus: string
{
    use HasValues;

    case PendingConfirmation = 'pending_confirmation';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case NoShow = 'no_show';

    public function isActive(): bool
    {
        return in_array($this, [self::PendingConfirmation, self::Confirmed], true);
    }
}
