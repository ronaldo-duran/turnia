<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Domain\Scheduling;

use App\Domain\DomainException;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus as Status;
use App\Models\Appointment;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Subject;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Every appointment write goes through here. */
final readonly class BookingService
{
    private const EXCLUSION_VIOLATION = '23P01';

    public function __construct(private AvailabilityService $availability, private TenantContext $context) {}

    public function book(Subject $subject, Service $service, Professional $professional, CarbonImmutable $startsAt, AppointmentSource $source, ?string $notes = null): Appointment
    {
        return $this->reserve($professional, function () use ($subject, $service, $professional, $startsAt, $source, $notes) {
            $this->ensureAvailable($service, $professional, $startsAt, $source);

            return Appointment::create([
                'contact_id' => $subject->contact_id,
                'subject_id' => $subject->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addMinutes($service->duration_minutes),
                'status' => $source === AppointmentSource::Whatsapp ? Status::PendingConfirmation : Status::Confirmed,
                'source' => $source,
                'notes' => $notes,
            ]);
        });
    }

    /** Idempotent, so a client can safely retry it. */
    public function confirm(Appointment $appointment): Appointment
    {
        $this->ensureActive($appointment);
        $appointment->update(['status' => Status::Confirmed]);

        return $appointment;
    }

    public function reschedule(Appointment $appointment, CarbonImmutable $startsAt, AppointmentSource $actor, ?Professional $professional = null): Appointment
    {
        $this->ensureActive($appointment);
        $this->ensurePolicy($appointment, $actor, 'reprogramar');
        $professional ??= $appointment->professional;

        return $this->reserve($professional, function () use ($appointment, $startsAt, $actor, $professional) {
            $this->ensureAvailable($appointment->service, $professional, $startsAt, $actor, $appointment);
            $appointment->update([
                'professional_id' => $professional->id,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addMinutes($appointment->service->duration_minutes),
                'reminder_sent_at' => null,
            ]);

            return $appointment->unsetRelation('professional');
        });
    }

    public function cancel(Appointment $appointment, AppointmentSource $actor, ?string $reason = null): Appointment
    {
        $this->ensureActive($appointment);
        $this->ensurePolicy($appointment, $actor, 'cancelar');
        $appointment->update(['status' => Status::Cancelled, 'cancelled_reason' => $reason]);

        return $appointment;
    }

    /** Outcome of a past appointment, recorded by the staff. */
    public function close(Appointment $appointment, Status $outcome): Appointment
    {
        if (! in_array($outcome, [Status::Completed, Status::NoShow], true)) {
            throw new DomainException('invalid_status', 'Estado de cierre no válido.');
        }
        $this->ensureActive($appointment);
        if ($appointment->starts_at->isFuture()) {
            throw new DomainException('appointment_in_future', 'La cita todavía no ha empezado.');
        }
        $appointment->update(['status' => $outcome]);

        return $appointment;
    }

    /**
     * Serializes bookings of one professional with a row lock, so buffers are also respected
     * under concurrency. The exclusion constraint remains the last word on overlaps.
     *
     * @param  Closure(): Appointment  $write
     */
    private function reserve(Professional $professional, Closure $write): Appointment
    {
        try {
            return DB::transaction(function () use ($professional, $write) {
                Professional::whereKey($professional->id)->lockForUpdate()->firstOrFail();

                return $write();
            });
        } catch (QueryException $e) {
            throw $e->getCode() === self::EXCLUSION_VIOLATION ? new SlotUnavailable : $e;
        }
    }

    private function ensureAvailable(Service $service, Professional $professional, CarbonImmutable $startsAt, AppointmentSource $actor, ?Appointment $ignore = null): void
    {
        $enforceNotice = $actor === AppointmentSource::Whatsapp;
        if (! $this->availability->isAvailable($service, $professional, $startsAt, $ignore, $enforceNotice)) {
            throw new SlotUnavailable;
        }
    }

    private function ensureActive(Appointment $appointment): void
    {
        if (! $appointment->status->isActive()) {
            throw new DomainException('appointment_not_active', 'La cita ya no está activa.', 409);
        }
    }

    /** Customers are bound by the cancellation policy; the staff is not. */
    private function ensurePolicy(Appointment $appointment, AppointmentSource $actor, string $verb): void
    {
        $hours = $this->context->require()->config()->cancellationPolicyHours();
        if ($actor === AppointmentSource::Whatsapp && $appointment->starts_at < now()->addHours($hours)) {
            throw new DomainException('cancellation_policy', "Solo se puede {$verb} con al menos {$hours} horas de anticipación.", 409);
        }
    }
}
