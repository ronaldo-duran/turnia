<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Resources\Agent;

use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Contact */
final class ContactResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'subjects' => SubjectResource::collection($this->subjects),
        ];
    }
}
