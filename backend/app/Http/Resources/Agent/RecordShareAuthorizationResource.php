<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Resources\Agent;

use App\Models\RecordShareAuthorization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RecordShareAuthorization */
final class RecordShareAuthorizationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'recipient_name' => $this->recipient_name,
            'requested_at' => $this->authorized_at->toIso8601String(),
        ];
    }
}
