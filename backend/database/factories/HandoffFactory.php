<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Factories;

use App\Enums\HandoffStatus;
use App\Models\Handoff;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Handoff> */
class HandoffFactory extends Factory
{
    protected $model = Handoff::class;

    public function definition(): array
    {
        return [
            'phone' => '+573995550000',
            'reason' => 'user_request',
            'summary' => 'Pide hablar con una persona.',
            'status' => HandoffStatus::Open,
        ];
    }
}
