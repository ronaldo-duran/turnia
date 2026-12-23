<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Resources\Agent;

use App\Models\Appointment;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Appointment */
final class AppointmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject' => ['id' => $this->subject_id, 'name' => $this->subject->name],
            'service' => ['id' => $this->service_id, 'name' => $this->service->name],
            'professional' => ['id' => $this->professional_id, 'name' => $this->professional->name],
            'starts_at' => LocalTime::iso($this->starts_at),
            'label' => LocalTime::label($this->starts_at),
            'status' => $this->status->value,
        ];
    }
}
