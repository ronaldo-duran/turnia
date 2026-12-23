<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Factories;

use App\Models\Subject;
use App\Models\Vaccination;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vaccination> */
class VaccinationFactory extends Factory
{
    protected $model = Vaccination::class;

    public function definition(): array
    {
        return [
            'subject_id' => Subject::factory(),
            'vaccine_name' => 'Rabia',
            'applied_at' => now()->subYear(),
            'next_due_at' => now()->addWeek(),
        ];
    }
}
