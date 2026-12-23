<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Agent;

use App\Models\Appointment;
use App\Models\Contact;
use App\Models\Subject;
use Illuminate\Http\Request;

/**
 * Every endpoint about a subject or an appointment requires contact_id, and answers 404 when it
 * is not the owner: a 403 would confirm that someone else's record exists.
 */
trait OwnedByContact
{
    protected function owner(Request $request): Contact
    {
        $data = $request->validate(['contact_id' => ['required', 'integer']]);

        return Contact::findOrFail((int) $data['contact_id']);
    }

    protected function ownedSubject(Request $request, int|string $subjectId): Subject
    {
        return $this->owner($request)->subjects()->findOrFail((int) $subjectId);
    }

    protected function ownedAppointment(Request $request, int|string $appointmentId): Appointment
    {
        return $this->owner($request)->appointments()->findOrFail((int) $appointmentId);
    }
}
