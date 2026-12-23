<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Agent;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agent\AppointmentResource;
use App\Http\Resources\Agent\ContactResource;
use App\Models\Contact;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

final class ContactController extends Controller
{
    /** Find a contact by phone */
    public function byPhone(string $phone): ContactResource
    {
        return new ContactResource(Contact::with('subjects')->where('phone', Phone::normalize($phone) ?? '')->firstOrFail());
    }

    /**
     * Register a contact
     *
     * Idempotent by phone: an existing contact is returned unchanged with status 200.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email'],
        ]);
        $phone = Phone::normalize($data['phone']) ?? throw ValidationException::withMessages(['phone' => 'Invalid phone.']);
        $contact = Contact::firstOrCreate(['phone' => $phone], ['name' => $data['name'], 'email' => $data['email'] ?? null]);

        return (new ContactResource($contact->load('subjects')))->response()->setStatusCode($contact->wasRecentlyCreated ? 201 : 200);
    }

    /** Appointments of a contact */
    public function appointments(Request $request, Contact $contact): AnonymousResourceCollection
    {
        $request->validate(['upcoming' => ['nullable', 'boolean']]);
        $query = $contact->appointments()->with(['subject', 'service', 'professional']);

        $appointments = $request->boolean('upcoming')
            ? $query->whereIn('status', [AppointmentStatus::PendingConfirmation, AppointmentStatus::Confirmed])
                ->where('starts_at', '>=', now())->orderBy('starts_at')->limit(10)->get()
            : $query->orderByDesc('starts_at')->limit(10)->get();

        return AppointmentResource::collection($appointments);
    }
}
