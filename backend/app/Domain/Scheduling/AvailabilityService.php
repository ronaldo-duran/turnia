<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Domain\Scheduling;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Professional;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\TimeOff;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Collection;

/**
 * Slots = schedule - time off - active appointments (with their buffers), in the tenant's time zone.
 *
 * The service must end within the working hours. The buffer is preparation time for the next
 * appointment, so it may run past closing time.
 */
final readonly class AvailabilityService
{
    public function __construct(private TenantContext $context) {}

    /** @return list<Slot> Soonest first */
    public function slots(SlotQuery $query): array
    {
        $timezone = $this->context->require()->timezone;
        $professionals = $this->professionals($query->service, $query->professional);
        if ($professionals->isEmpty() || $query->limit < 1) {
            return [];
        }

        $today = CarbonImmutable::now($timezone)->startOfDay();
        $first = $query->date !== null ? CarbonImmutable::parse($query->date, $timezone)->startOfDay() : $today;
        $days = $query->date !== null ? 1 : $query->horizonDays;
        $busy = $this->busyRanges($professionals, $first, $first->addDays($days), $query->ignore);

        $slots = [];
        for ($i = 0; $i < $days; $i++) {
            $daySlots = [];
            foreach ($professionals as $professional) {
                foreach ($this->candidates($professional, $query->service, $first->addDays($i)) as $start) {
                    if ($query->partOfDay !== null && ! $query->partOfDay->contains($start)) {
                        continue;
                    }
                    if ($this->isFree($start, $query, $busy[$professional->id] ?? [])) {
                        $daySlots[] = new Slot($professional, $start, $start->addMinutes($query->service->duration_minutes));
                    }
                }
            }
            usort($daySlots, fn (Slot $a, Slot $b) => [$a->startsAt, $a->professional->id] <=> [$b->startsAt, $b->professional->id]);
            array_push($slots, ...$daySlots);
            if (count($slots) >= $query->limit) {
                break;
            }
        }

        return array_slice($slots, 0, $query->limit);
    }

    /** Whether the exact start time can be booked. Unlike slots(), it is not tied to the slot grid. */
    public function isAvailable(Service $service, Professional $professional, CarbonImmutable $start, ?Appointment $ignore = null, bool $enforceNotice = true): bool
    {
        if ($this->professionals($service, $professional)->isEmpty()) {
            return false;
        }
        $local = $start->setTimezone($this->context->require()->timezone);
        $day = $local->startOfDay();
        $end = $local->addMinutes($service->duration_minutes);

        $insideSchedule = $professional->schedules->contains(function (Schedule $schedule) use ($day, $local, $end) {
            [$opens, $closes] = $this->bounds($schedule, $day);

            return $schedule->weekday === $day->isoWeekday() && $local >= $opens && $end <= $closes;
        });

        return $insideSchedule && $this->isFree(
            $local,
            new SlotQuery($service, $professional, ignore: $ignore, enforceNotice: $enforceNotice),
            $this->busyRanges(collect([$professional]), $day, $day->addDay(), $ignore)[$professional->id] ?? [],
        );
    }

    /** @return Collection<int, Professional> */
    private function professionals(Service $service, ?Professional $professional): Collection
    {
        if (! $service->active) {
            return collect();
        }

        return Professional::with('schedules')
            ->where('active', true)
            ->when($professional, fn ($q) => $q->whereKey($professional?->id))
            ->whereHas('services', fn ($q) => $q->whereKey($service->id))
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /** @return Generator<CarbonImmutable> */
    private function candidates(Professional $professional, Service $service, CarbonImmutable $day): Generator
    {
        $step = $this->context->require()->config()->slotIntervalMinutes();
        foreach ($professional->schedules->where('weekday', $day->isoWeekday()) as $schedule) {
            [$opens, $closes] = $this->bounds($schedule, $day);
            for ($start = $opens; $start->addMinutes($service->duration_minutes) <= $closes; $start = $start->addMinutes($step)) {
                yield $start;
            }
        }
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function bounds(Schedule $schedule, CarbonImmutable $day): array
    {
        return [$day->setTimeFromTimeString($schedule->start_time), $day->setTimeFromTimeString($schedule->end_time)];
    }

    /** @param list<array{CarbonImmutable, CarbonImmutable}> $busy */
    private function isFree(CarbonImmutable $start, SlotQuery $query, array $busy): bool
    {
        $notice = $query->enforceNotice ? $this->context->require()->config()->minBookingNoticeHours() : 0;
        if ($start < now()->addHours($notice)) {
            return false;
        }
        $end = $start->addMinutes($query->service->duration_minutes + $query->service->buffer_minutes);
        foreach ($busy as [$from, $to]) {
            if ($start < $to && $end > $from) {
                return false;
            }
        }

        return true;
    }

    /**
     * Appointments (including the buffer of their service) and time off, by professional.
     *
     * @param  Collection<int, Professional>  $professionals
     * @return array<int, list<array{CarbonImmutable, CarbonImmutable}>>
     */
    private function busyRanges(Collection $professionals, CarbonImmutable $from, CarbonImmutable $to, ?Appointment $ignore): array
    {
        $ids = $professionals->pluck('id');
        $busy = [];

        // The window is widened by a day so buffers that cross midnight are not missed.
        $appointments = Appointment::with('service')
            ->whereIn('professional_id', $ids)
            ->where('status', '!=', AppointmentStatus::Cancelled)
            ->where('starts_at', '<', $to->addDay()->utc())
            ->where('ends_at', '>', $from->subDay()->utc())
            ->when($ignore, fn ($q) => $q->whereKeyNot($ignore?->id))
            ->get();
        foreach ($appointments as $appointment) {
            $busy[$appointment->professional_id][] = [
                $appointment->starts_at,
                $appointment->ends_at->addMinutes($appointment->service->buffer_minutes),
            ];
        }

        foreach (TimeOff::whereIn('professional_id', $ids)->where('starts_at', '<', $to->addDay()->utc())->where('ends_at', '>', $from->utc())->get() as $timeOff) {
            $busy[$timeOff->professional_id][] = [$timeOff->starts_at, $timeOff->ends_at];
        }

        return $busy;
    }
}
