<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Factories;

use App\Models\Professional;
use App\Models\TimeOff;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TimeOff> */
class TimeOffFactory extends Factory
{
    protected $model = TimeOff::class;

    public function definition(): array
    {
        return [
            'professional_id' => Professional::factory(),
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(2),
        ];
    }
}
