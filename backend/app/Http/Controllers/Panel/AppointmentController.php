<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Domain\Scheduling\AvailabilityService;
use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\Slot;
use App\Domain\Scheduling\SlotQuery;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Subject;
use App\Support\LocalTime;
use App\Support\Tenancy\TenantContext;
use App\Support\TenantRule;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Calendar. Times travel as wall-clock strings in the tenant's zone, so the browser's zone is irrelevant. */
final class AppointmentController extends Controller
{
    private const WALL_CLOCK = 'Y-m-d\TH:i:s';

    public function __construct(private readonly TenantContext $context, private readonly BookingService $booking) {}

    public function index(): View
    {
        Gate::authorize('viewAny', Appointment::class);

        return view('panel.appointments.index', [
            'services' => Service::where('active', true)->orderBy('name')->pluck('name', 'id'),
            'professionals' => Professional::where('active', true)->orderBy('name')->pluck('name', 'id'),
            'now' => now($this->context->require()->timezone)->format(self::WALL_CLOCK),
        ]);
    }

    public function events(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Appointment::class);
        $data = $request->validate(['start' => ['required', 'date'], 'end' => ['required', 'date', 'after:start'], 'professional_id' => ['nullable', 'integer']]);

        $appointments = Appointment::with(['subject.contact', 'service', 'professional'])
            ->where('status', '!=', AppointmentStatus::Cancelled)
            ->where('starts_at', '<', $this->parse($data['end'])->utc())
            ->where('ends_at', '>', $this->parse($data['start'])->utc())
            ->when($data['professional_id'] ?? null, fn ($q, $id) => $q->where('professional_id', $id))
            ->get();

        return response()->json($appointments->map($this->event(...)));
    }

    public function slots(Request $request, AvailabilityService $availability): JsonResponse
    {
        Gate::authorize('viewAny', Appointment::class);
        $data = $request->validate([
            'service_id' => ['required', TenantRule::exists('services')],
            'professional_id' => ['nullable', TenantRule::exists('professionals')],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);
        $slots = $availability->slots(new SlotQuery(
            Service::findOrFail((int) $data['service_id']),
            isset($data['professional_id']) ? Professional::findOrFail((int) $data['professional_id']) : null,
            $data['date'],
            limit: 100,
            enforceNotice: false,
        ));

        return response()->json(array_map(fn (Slot $s) => [
            'start' => $s->startsAt->format(self::WALL_CLOCK),
            'time' => $s->startsAt->format('H:i'),
            'professional_id' => $s->professional->id,
            'professional' => $s->professional->name,
        ], $slots));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Appointment::class);
        $data = $request->validate([
            'subject_id' => ['required', TenantRule::exists('subjects')],
            'service_id' => ['required', TenantRule::exists('services')],
            'professional_id' => ['required', TenantRule::exists('professionals')],
            'start' => ['required', 'date_format:'.self::WALL_CLOCK],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $appointment = $this->booking->book(
            Subject::findOrFail((int) $data['subject_id']),
            Service::findOrFail((int) $data['service_id']),
            Professional::findOrFail((int) $data['professional_id']),
            $this->parse($data['start']),
            AppointmentSource::Panel,
            $data['notes'] ?? null,
        );

        return response()->json($this->event($appointment), 201);
    }

    public function move(Request $request, Appointment $appointment): JsonResponse
    {
        Gate::authorize('update', $appointment);
        $data = $request->validate(['start' => ['required', 'date_format:'.self::WALL_CLOCK]]);

        return response()->json($this->event($this->booking->reschedule($appointment, $this->parse($data['start']), AppointmentSource::Panel)));
    }

    public function status(Request $request, Appointment $appointment): JsonResponse
    {
        Gate::authorize('update', $appointment);
        $data = $request->validate([
            'status' => ['required', Rule::in(['confirmed', 'cancelled', 'completed', 'no_show'])],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);
        $appointment = match ($status = AppointmentStatus::from($data['status'])) {
            AppointmentStatus::Confirmed => $this->booking->confirm($appointment),
            AppointmentStatus::Cancelled => $this->booking->cancel($appointment, AppointmentSource::Panel, $data['reason'] ?? null),
            default => $this->booking->close($appointment, $status),
        };

        return response()->json($this->event($appointment));
    }

    private function parse(string $wallClock): CarbonImmutable
    {
        return CarbonImmutable::parse($wallClock, $this->context->require()->timezone);
    }

    /** @return array<string, mixed> */
    private function event(Appointment $appointment): array
    {
        $appointment->loadMissing(['subject.contact', 'service', 'professional']);

        return [
            'id' => $appointment->id,
            'title' => $appointment->subject->name.' · '.$appointment->service->name,
            'start' => LocalTime::local($appointment->starts_at)->format(self::WALL_CLOCK),
            'end' => LocalTime::local($appointment->ends_at)->format(self::WALL_CLOCK),
            'editable' => $appointment->status->isActive(),
            'classNames' => ['appointment-'.$appointment->status->value],
            'extendedProps' => [
                'status' => $appointment->status->value,
                'statusLabel' => $appointment->status->label(),
                'when' => LocalTime::label($appointment->starts_at),
                'subject' => $appointment->subject->name,
                'subjectUrl' => route('panel.subjects.show', $appointment->subject_id),
                'contact' => $appointment->subject->contact->name,
                'phone' => $appointment->subject->contact->phone,
                'service' => $appointment->service->name,
                'professional' => $appointment->professional->name,
                'source' => $appointment->source->label(),
                'notes' => $appointment->notes,
            ],
        ];
    }
}
