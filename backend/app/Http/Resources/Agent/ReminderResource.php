<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Resources\Agent;

use App\Models\Reminder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Reminder */
final class ReminderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'type' => $this->type,
            'description' => $this->description,
            'due_date' => $this->due_date->toDateString(),
        ];
    }
}
