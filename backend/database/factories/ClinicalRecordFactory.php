<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Factories;

use App\Models\ClinicalRecord;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ClinicalRecord> */
class ClinicalRecordFactory extends Factory
{
    protected $model = ClinicalRecord::class;

    public function definition(): array
    {
        return [
            'subject_id' => Subject::factory(),
            'occurred_at' => now()->subMonth(),
            'reason_for_visit' => 'Control anual',
            'physical_exam' => ['weight_kg' => 12.4, 'temperature_c' => 38.5],
            'diagnosis' => 'DIAGNOSTICO-RESERVADO',
            'treatment_plan' => 'TRATAMIENTO-RESERVADO',
            'prescriptions' => [['drug' => 'MEDICAMENTO-RESERVADO', 'dose' => '1 tableta', 'frequency' => 'cada 24 h']],
        ];
    }

    public function signed(): static
    {
        return $this->state(['signed_at' => now()]);
    }
}
