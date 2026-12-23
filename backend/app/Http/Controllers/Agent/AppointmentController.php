<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Agent;

use App\Domain\Scheduling\BookingService;
use App\Enums\AppointmentSource;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agent\AppointmentResource;
use App\Models\Appointment;
use App\Models\Professional;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AppointmentController extends Controller
{
    use OwnedByContact;

    public function __construct(private readonly BookingService $booking) {}

    /**
     * Book an appointment
     *
     * It is created as `pending_confirmation`, which already holds the slot.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'contact_id' => ['required', 'integer'],
            'subject_id' => ['required', 'integer'],
            'service_id' => ['required', 'integer'],
            'professional_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $appointment = $this->booking->book(
            $this->ownedSubject($request, $data['subject_id']),
            Service::findOrFail((int) $data['service_id']),
            Professional::findOrFail((int) $data['professional_id']),
            CarbonImmutable::parse($data['starts_at']),
            AppointmentSource::Whatsapp,
            $data['notes'] ?? null,
        );

        return $this->present($appointment)->response()->setStatusCode(201);
    }

    /** Confirm an appointment */
    public function confirm(Request $request, int $appointment): AppointmentResource
    {
        return $this->present($this->booking->confirm($this->ownedAppointment($request, $appointment)));
    }

    /** Reschedule an appointment */
    public function reschedule(Request $request, int $appointment): AppointmentResource
    {
        $data = $request->validate([
            'contact_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP'],
            'professional_id' => ['nullable', 'integer'],
        ]);

        return $this->present($this->booking->reschedule(
            $this->ownedAppointment($request, $appointment),
            CarbonImmutable::parse($data['starts_at']),
            AppointmentSource::Whatsapp,
            isset($data['professional_id']) ? Professional::findOrFail((int) $data['professional_id']) : null,
        ));
    }

    /** Cancel an appointment */
    public function cancel(Request $request, int $appointment): AppointmentResource
    {
        $data = $request->validate(['contact_id' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:200']]);

        return $this->present($this->booking->cancel($this->ownedAppointment($request, $appointment), AppointmentSource::Whatsapp, $data['reason'] ?? null));
    }

    private function present(Appointment $appointment): AppointmentResource
    {
        return new AppointmentResource($appointment->loadMissing(['subject', 'service', 'professional']));
    }
}
