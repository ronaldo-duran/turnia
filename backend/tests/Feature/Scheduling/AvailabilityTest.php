<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature\Scheduling;

use App\Domain\Scheduling\AvailabilityService;
use App\Domain\Scheduling\Slot;
use App\Domain\Scheduling\SlotQuery;
use App\Enums\AppointmentStatus;
use App\Enums\PartOfDay;
use App\Models\Appointment;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class AvailabilityTest extends TestCase
{
    use BuildsSchedules;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        // Monday, 07:00 in Bogota.
        CarbonImmutable::setTestNow('2026-03-02 12:00:00');
        $this->tenant = $this->actingInTenant($this->makeTenant(['settings' => ['min_booking_notice_hours' => 2, 'slot_interval_minutes' => 30]]));
    }

    /** @return list<string> */
    private function times(SlotQuery $query, string $format = 'D H:i'): array
    {
        return array_map(fn (Slot $s) => $s->startsAt->format($format), app(AvailabilityService::class)->slots($query));
    }

    private function appointment(Professional $professional, Service $service, string $start, AppointmentStatus $status = AppointmentStatus::Confirmed): Appointment
    {
        return Appointment::factory()->create([
            'professional_id' => $professional->id, 'service_id' => $service->id, 'status' => $status,
            'starts_at' => $this->local($start), 'ends_at' => $this->local($start)->addMinutes($service->duration_minutes),
        ]);
    }

    public function test_slots_follow_the_schedule_in_the_tenant_time_zone(): void
    {
        $service = Service::factory()->create(['duration_minutes' => 60]);
        $this->professionalFor($service, [2 => [['08:00', '10:00'], ['14:00', '15:00']]]);

        $slots = app(AvailabilityService::class)->slots(new SlotQuery($service, date: '2026-03-03'));

        $this->assertSame(['08:00', '08:30', '09:00', '14:00'], array_map(fn (Slot $s) => $s->startsAt->format('H:i'), $slots));
        $this->assertSame('2026-03-03T13:00:00+00:00', $slots[0]->startsAt->utc()->toIso8601String());
    }

    public function test_minimum_notice_is_respected(): void
    {
        $service = Service::factory()->create();
        $this->professionalFor($service, [1 => [['08:00', '11:00']]]);

        $this->assertSame(['Mon 09:00', 'Mon 09:30'], $this->times(new SlotQuery($service, limit: 2)));
        $this->assertSame(['Mon 08:00'], $this->times(new SlotQuery($service, limit: 1, enforceNotice: false)));
    }

    public function test_existing_appointments_and_their_buffer_block_slots(): void
    {
        $service = Service::factory()->create(['duration_minutes' => 30, 'buffer_minutes' => 15]);
        $professional = $this->professionalFor($service, [2 => [['08:00', '11:00']]]);
        $this->appointment($professional, $service, '2026-03-03 09:00');

        // 08:30 would need the room until 09:15; 09:30 is still in the buffer of the 09:00 appointment.
        $this->assertSame(['08:00', '10:00', '10:30'], $this->times(new SlotQuery($service, date: '2026-03-03'), 'H:i'));
    }

    public function test_cancelled_appointments_free_the_slot_and_pending_ones_hold_it(): void
    {
        $service = Service::factory()->create(['duration_minutes' => 60]);
        $professional = $this->professionalFor($service, [2 => [['08:00', '10:00']]]);
        $this->appointment($professional, $service, '2026-03-03 08:00', AppointmentStatus::Cancelled);
        $this->appointment($professional, $service, '2026-03-03 09:00', AppointmentStatus::PendingConfirmation);

        $this->assertSame(['08:00'], $this->times(new SlotQuery($service, date: '2026-03-03'), 'H:i'));
    }

    public function test_time_off_blocks_partially_and_across_days(): void
    {
        $service = Service::factory()->create(['duration_minutes' => 60]);
        $professional = $this->professionalFor($service, [2 => [['08:00', '12:00']], 3 => [['08:00', '12:00']]]);
        TimeOff::factory()->create(['professional_id' => $professional->id, 'starts_at' => $this->local('2026-03-03 10:00'), 'ends_at' => $this->local('2026-03-04 09:30')]);

        $this->assertSame(
            ['Tue 08:00', 'Tue 08:30', 'Tue 09:00', 'Wed 09:30', 'Wed 10:00', 'Wed 10:30', 'Wed 11:00'],
            $this->times(new SlotQuery($service, limit: 7)),
        );
    }

    public function test_search_continues_on_following_days(): void
    {
        $service = Service::factory()->create();
        $this->professionalFor($service, [5 => [['08:00', '08:30']]]);

        $this->assertSame(['2026-03-06', '2026-03-13'], $this->times(new SlotQuery($service, limit: 2), 'Y-m-d'));
    }

    public function test_late_evening_slots_belong_to_the_local_day_even_when_utc_is_the_next_one(): void
    {
        $service = Service::factory()->create();
        $professional = $this->professionalFor($service, [2 => [['19:00', '21:00']]]);
        $this->appointment($professional, $service, '2026-03-03 19:30');

        $this->assertSame(['19:00', '20:00', '20:30'], $this->times(new SlotQuery($service, date: '2026-03-03'), 'H:i'));
        $this->assertSame([], $this->times(new SlotQuery($service, date: '2026-03-04')));
    }

    public function test_daylight_saving_change_keeps_wall_clock_hours(): void
    {
        $this->tenant->update(['timezone' => 'America/New_York']);
        $service = Service::factory()->create();
        $this->professionalFor($service, [6 => [['09:00', '09:30']], 7 => [['09:00', '09:30']]]);

        // Clocks move forward on Sunday 2026-03-08.
        $slots = app(AvailabilityService::class)->slots(new SlotQuery($service, limit: 2));
        $this->assertSame(['14:00', '13:00'], array_map(fn (Slot $s) => $s->startsAt->utc()->format('H:i'), $slots));
        $this->assertSame('09:00', $slots[1]->startsAt->format('H:i'));
    }

    public function test_part_of_day_filter(): void
    {
        $service = Service::factory()->create(['duration_minutes' => 60]);
        $this->professionalFor($service, [2 => [['11:00', '14:00']]]);

        $this->assertSame(['11:00', '11:30'], $this->times(new SlotQuery($service, date: '2026-03-03', partOfDay: PartOfDay::Morning), 'H:i'));
        $this->assertSame(['12:00', '12:30', '13:00'], $this->times(new SlotQuery($service, date: '2026-03-03', partOfDay: PartOfDay::Afternoon), 'H:i'));
    }

    public function test_only_active_professionals_who_offer_the_service_are_considered(): void
    {
        $service = Service::factory()->create();
        $week = [2 => [['08:00', '08:30']]];
        $first = $this->professionalFor($service, $week);
        $second = $this->professionalFor($service, $week);
        $this->professionalFor($service, $week)->update(['active' => false]);
        $unrelated = $this->professionalFor(Service::factory()->create(), $week);

        $slots = app(AvailabilityService::class)->slots(new SlotQuery($service, date: '2026-03-03'));

        $this->assertSame([$first->id, $second->id], array_map(fn (Slot $s) => $s->professional->id, $slots));
        $this->assertSame([], $this->times(new SlotQuery($service, $unrelated, '2026-03-03')));
        $this->assertCount(1, $this->times(new SlotQuery($service, $second, '2026-03-03')));
    }

    public function test_inactive_services_have_no_slots(): void
    {
        $service = Service::factory()->create(['active' => false]);
        $this->professionalFor($service, [2 => [['08:00', '12:00']]]);

        $this->assertSame([], $this->times(new SlotQuery($service)));
    }

    public function test_past_dates_have_no_slots(): void
    {
        $service = Service::factory()->create();
        $this->professionalFor($service, [1 => [['08:00', '12:00']]]);

        $this->assertSame([], $this->times(new SlotQuery($service, date: '2026-02-23')));
    }
}
