<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Agent;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agent\AppointmentResource;
use App\Models\Appointment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class AppointmentReminderController extends Controller
{
    /**
     * Claim due reminders
     *
     * Returns the appointments that start within the given hours and marks them as reminded, so two runs never send the
     * same one. Appointments touched in the last six hours are left out: the customer has just talked about them.
     */
    public function claim(Request $request): JsonResponse
    {
        $data = $request->validate(['hours' => ['required', 'integer', 'between:1,72'], 'limit' => ['integer', 'between:1,100']]);

        $appointments = DB::transaction(function () use ($data) {
            $due = Appointment::with(['contact', 'subject', 'service', 'professional'])
                ->whereIn('status', [AppointmentStatus::PendingConfirmation, AppointmentStatus::Confirmed])
                ->whereNull('reminder_sent_at')
                ->whereBetween('starts_at', [now()->addHour(), now()->addHours((int) $data['hours'])])
                ->where('updated_at', '<=', now()->subHours(6))
                ->orderBy('starts_at')->limit((int) ($data['limit'] ?? 50))
                ->lock('for update skip locked')->get();
            Appointment::whereKey($due->modelKeys())->update(['reminder_sent_at' => now()]);

            return $due;
        });

        return response()->json($appointments->map(fn (Appointment $appointment) => [
            'contact' => ['name' => $appointment->contact->name, 'phone' => $appointment->contact->phone],
            'appointment' => (new AppointmentResource($appointment))->resolve($request),
        ]));
    }

    /** Release a reminder that could not be sent */
    public function release(int $appointment): Response
    {
        // Without touching updated_at, so that the next run finds it.
        Appointment::whereKey($appointment)->toBase()->update(['reminder_sent_at' => null]);

        return response()->noContent();
    }
}
