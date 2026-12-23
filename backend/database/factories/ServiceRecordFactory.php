<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Factories;

use App\Enums\ServiceRecordType;
use App\Models\Professional;
use App\Models\ServiceRecord;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ServiceRecord> */
class ServiceRecordFactory extends Factory
{
    protected $model = ServiceRecord::class;

    public function definition(): array
    {
        return [
            'subject_id' => Subject::factory(),
            'professional_id' => Professional::factory(),
            'occurred_at' => now()->subMonth(),
            'type' => ServiceRecordType::Service,
            'summary' => 'Corte',
            'data' => [],
        ];
    }
}
