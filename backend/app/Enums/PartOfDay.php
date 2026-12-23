<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Enums;

use Carbon\CarbonInterface;

enum PartOfDay: string
{
    use HasValues;

    case Morning = 'morning';
    case Afternoon = 'afternoon';

    /** Expects a time in the tenant's time zone. Noon belongs to the afternoon. */
    public function contains(CarbonInterface $local): bool
    {
        return ($local->hour < 12) === ($this === self::Morning);
    }
}
