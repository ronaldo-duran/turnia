<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Agent;

use App\Enums\HandoffStatus;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Handoff;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class HandoffController extends Controller
{
    /** Register that a conversation was handed to a person */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'external_conversation_id' => ['nullable', 'string', 'max:64'],
            'reason' => ['required', 'string', 'max:64'],
            'summary' => ['required', 'string', 'max:4000'],
        ]);
        $phone = Phone::normalize($data['phone']) ?? throw ValidationException::withMessages(['phone' => 'Invalid phone.']);
        $handoff = Handoff::create([
            ...$data,
            'phone' => $phone,
            'contact_id' => Contact::where('phone', $phone)->value('id'),
            'status' => HandoffStatus::Open,
        ]);

        return response()->json(['id' => $handoff->id, 'status' => $handoff->status->value], 201);
    }
}
