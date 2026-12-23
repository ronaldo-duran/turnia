<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Domain\Scheduling;

use App\Models\Professional;
use Carbon\CarbonImmutable;

/** A bookable time, in the tenant's time zone. */
final readonly class Slot
{
    public function __construct(
        public Professional $professional,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
    ) {}
}
