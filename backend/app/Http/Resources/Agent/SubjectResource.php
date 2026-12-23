<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Resources\Agent;

use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Subject */
final class SubjectResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type->value,
            'birthdate' => $this->birthdate?->toDateString(),
            'species' => $this->resource->details()['species'] ?? null,
            'breed' => $this->resource->details()['breed'] ?? null,
        ];
    }
}
