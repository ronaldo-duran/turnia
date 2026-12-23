<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature\Scheduling;

use App\Models\Professional;
use App\Models\Schedule;
use App\Models\Service;
use Carbon\CarbonImmutable;

trait BuildsSchedules
{
    /** @param array<int, list<array{string, string}>> $week ISO weekday => ranges */
    protected function professionalFor(Service $service, array $week): Professional
    {
        $professional = Professional::factory()->create();
        $professional->services()->attach($service);
        foreach ($week as $weekday => $ranges) {
            foreach ($ranges as [$start, $end]) {
                Schedule::factory()->create(['professional_id' => $professional->id, 'weekday' => $weekday, 'start_time' => $start, 'end_time' => $end]);
            }
        }

        return $professional;
    }

    protected function local(string $time, string $timezone = 'America/Bogota'): CarbonImmutable
    {
        return CarbonImmutable::parse($time, $timezone);
    }
}
