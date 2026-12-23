<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Agent;

use App\Domain\Scheduling\AvailabilityService;
use App\Domain\Scheduling\Slot;
use App\Domain\Scheduling\SlotQuery;
use App\Enums\PartOfDay;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Professional;
use App\Models\Service;
use App\Support\LocalTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AvailabilityController extends Controller
{
    /**
     * Next free slots
     *
     * Soonest first, in the tenant's time zone.
     */
    public function __invoke(Request $request, AvailabilityService $availability): JsonResponse
    {
        $data = $request->validate([
            'service_id' => ['required', 'integer'],
            'professional_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'part_of_day' => ['nullable', Rule::enum(PartOfDay::class)],
            'limit' => ['nullable', 'integer', 'between:1,20'],
            // The appointment being rescheduled, so that it does not block itself.
            'ignore_appointment_id' => ['nullable', 'integer'],
        ]);
        $slots = $availability->slots(new SlotQuery(
            service: Service::findOrFail((int) $data['service_id']),
            professional: isset($data['professional_id']) ? Professional::findOrFail((int) $data['professional_id']) : null,
            date: $data['date'] ?? null,
            partOfDay: isset($data['part_of_day']) ? PartOfDay::from($data['part_of_day']) : null,
            limit: (int) ($data['limit'] ?? 5),
            ignore: isset($data['ignore_appointment_id']) ? Appointment::find((int) $data['ignore_appointment_id']) : null,
        ));

        return response()->json(['slots' => array_map(fn (Slot $slot) => [
            'starts_at' => $slot->startsAt->toIso8601String(),
            'label' => LocalTime::label($slot->startsAt),
            'professional' => ['id' => $slot->professional->id, 'name' => $slot->professional->name],
        ], $slots)]);
    }
}
