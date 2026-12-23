<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Domain\Scheduling;

use App\Enums\PartOfDay;
use App\Models\Appointment;
use App\Models\Professional;
use App\Models\Service;

final readonly class SlotQuery
{
    public function __construct(
        public Service $service,
        public ?Professional $professional = null,
        /** Local date (Y-m-d). Null searches from today. */
        public ?string $date = null,
        public ?PartOfDay $partOfDay = null,
        public int $limit = 6,
        public int $horizonDays = 30,
        /** The appointment being moved does not block itself. */
        public ?Appointment $ignore = null,
        /** Staff may book with less notice than customers. */
        public bool $enforceNotice = true,
    ) {}
}
