<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Agent;

use App\Domain\Clinical\RecordShareService;
use App\Enums\ShareChannel;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agent\RecordShareAuthorizationResource;
use App\Models\RecordShareAuthorization;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RecordShareRequestController extends Controller
{
    use OwnedByContact;

    /**
     * Request that the clinic sends the clinical history to a third party
     *
     * Creates a request for the clinic to review. It does not send or return any clinical content.
     */
    public function store(Request $request, int $subject, RecordShareService $sharing): JsonResponse
    {
        $data = $request->validate([
            'contact_id' => ['required', 'integer'],
            'recipient_name' => ['required', 'string', 'max:160'],
            'recipient_email' => ['nullable', 'required_without:recipient_phone', 'email'],
            'recipient_phone' => ['nullable', 'string', 'max:16'],
            // Literal text of the owner's authorization.
            'authorization_text' => ['required', 'string', 'max:2000'],
        ]);
        $owned = $this->ownedSubject($request, $subject);
        $authorization = $sharing->request($owned, $owned->contact, [
            'recipient_name' => $data['recipient_name'],
            'recipient_email' => $data['recipient_email'] ?? null,
            'recipient_phone' => $data['recipient_phone'] ?? null,
            'evidence' => $data['authorization_text'],
        ], ShareChannel::Whatsapp);

        return (new RecordShareAuthorizationResource($authorization))->response()->setStatusCode(201);
    }

    /** Status of a request */
    #[QueryParameter('contact_id', 'Owner of the subject. Anyone else gets a 404.', required: true, type: 'int')]
    public function show(Request $request, int $subject, int $shareRequest): RecordShareAuthorizationResource
    {
        return new RecordShareAuthorizationResource(
            RecordShareAuthorization::whereBelongsTo($this->ownedSubject($request, $subject))->findOrFail($shareRequest)
        );
    }
}
