<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature\Scheduling;

use App\Domain\DomainException;
use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\SlotUnavailable;
use App\Enums\AppointmentSource as Source;
use App\Enums\AppointmentStatus as Status;
use App\Models\Appointment;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Subject;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use BuildsSchedules;

    private Service $service;

    private Professional $professional;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-03-02 12:00:00');
        $this->actingInTenant($this->makeTenant(['settings' => ['min_booking_notice_hours' => 2, 'cancellation_policy_hours' => 12]]));
        $this->service = Service::factory()->create(['duration_minutes' => 30, 'buffer_minutes' => 15]);
        $this->professional = $this->professionalFor($this->service, [1 => [['08:00', '18:00']], 2 => [['08:00', '18:00']]]);
        $this->subject = Subject::factory()->create();
    }

    private function booking(): BookingService
    {
        return app(BookingService::class);
    }

    private function book(string $local, Source $source = Source::Whatsapp): Appointment
    {
        return $this->booking()->book($this->subject, $this->service, $this->professional, $this->local($local), $source);
    }

    public function test_whatsapp_bookings_start_pending_and_panel_ones_confirmed(): void
    {
        $pending = $this->book('2026-03-03 09:00');
        $this->assertSame(Status::PendingConfirmation, $pending->status);
        $this->assertSame($this->subject->contact_id, $pending->contact_id);
        $this->assertSame(Status::Confirmed, $this->book('2026-03-03 10:00', Source::Panel)->status);

        $this->booking()->confirm($pending);
        $this->assertSame(Status::Confirmed, $this->booking()->confirm($pending)->status);
    }

    public function test_overlaps_and_buffers_are_rejected(): void
    {
        $this->book('2026-03-03 09:00');

        foreach (['2026-03-03 09:00', '2026-03-03 09:15', '2026-03-03 09:30', '2026-03-03 08:30'] as $time) {
            try {
                $this->book($time);
                $this->fail("$time was accepted.");
            } catch (SlotUnavailable) {
            }
        }
        $this->assertSame(Status::PendingConfirmation, $this->book('2026-03-03 09:45')->status);
    }

    public function test_times_outside_the_schedule_or_without_notice_are_rejected(): void
    {
        foreach (['2026-03-03 07:30', '2026-03-03 17:45', '2026-03-04 09:00', '2026-03-02 08:30'] as $time) {
            try {
                $this->book($time);
                $this->fail("$time was accepted.");
            } catch (SlotUnavailable) {
            }
        }
        // The staff can book with short notice.
        $this->assertSame(Status::Confirmed, $this->book('2026-03-02 08:30', Source::Panel)->status);
    }

    public function test_the_database_rejects_overlaps_written_around_the_service(): void
    {
        $appointment = $this->book('2026-03-03 09:00');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('appointments_no_overlap');
        $appointment->replicate()->fill(['starts_at' => $this->local('2026-03-03 09:20'), 'ends_at' => $this->local('2026-03-03 09:50')])->save();
    }

    public function test_the_database_allows_back_to_back_and_cancelled_overlaps(): void
    {
        $appointment = $this->book('2026-03-03 09:00');
        $appointment->replicate()->fill(['starts_at' => $appointment->ends_at, 'ends_at' => $appointment->ends_at->addMinutes(30)])->save();
        $appointment->replicate()->fill(['status' => Status::Cancelled])->save();

        $this->assertSame(3, Appointment::count());
    }

    public function test_rescheduling_can_overlap_its_own_previous_time(): void
    {
        $appointment = $this->book('2026-03-03 09:00');

        $this->booking()->reschedule($appointment, $this->local('2026-03-03 09:15'), Source::Whatsapp);

        $this->assertSame('09:15', $appointment->fresh()?->starts_at->setTimezone('America/Bogota')->format('H:i'));
        $this->assertSame(30, (int) $appointment->starts_at->diffInMinutes($appointment->ends_at));
    }

    public function test_rescheduling_to_a_taken_time_keeps_the_original(): void
    {
        $this->book('2026-03-03 11:00');
        $appointment = $this->book('2026-03-03 09:00');

        try {
            $this->booking()->reschedule($appointment, $this->local('2026-03-03 11:00'), Source::Whatsapp);
            $this->fail('Double booking.');
        } catch (SlotUnavailable) {
            $this->assertSame('09:00', $appointment->fresh()?->starts_at->setTimezone('America/Bogota')->format('H:i'));
        }
    }

    public function test_cancellation_policy_binds_customers_but_not_staff(): void
    {
        $appointment = $this->book('2026-03-02 15:00');

        foreach ([fn () => $this->booking()->cancel($appointment, Source::Whatsapp),
            fn () => $this->booking()->reschedule($appointment, $this->local('2026-03-03 09:00'), Source::Whatsapp)] as $attempt) {
            try {
                $attempt();
                $this->fail('Policy ignored.');
            } catch (DomainException $e) {
                $this->assertSame('cancellation_policy', $e->errorCode);
            }
        }

        $this->booking()->cancel($appointment, Source::Panel, 'Lo pidió por teléfono');
        $this->assertSame(Status::Cancelled, $appointment->fresh()?->status);
        $this->assertSame(Status::PendingConfirmation, $this->book('2026-03-02 15:00')->status);
    }

    public function test_cancelled_appointments_cannot_change(): void
    {
        $appointment = $this->book('2026-03-03 09:00');
        $this->booking()->cancel($appointment, Source::Whatsapp);

        $this->expectException(DomainException::class);
        $this->booking()->confirm($appointment);
    }

    public function test_an_appointment_is_closed_only_after_it_starts(): void
    {
        $appointment = $this->book('2026-03-03 09:00');

        try {
            $this->booking()->close($appointment, Status::Completed);
            $this->fail('Closed a future appointment.');
        } catch (DomainException $e) {
            $this->assertSame('appointment_in_future', $e->errorCode);
        }

        CarbonImmutable::setTestNow('2026-03-03 16:00:00');
        $this->assertSame(Status::NoShow, $this->booking()->close($appointment, Status::NoShow)->status);
    }
}
