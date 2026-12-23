<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Factories;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Appointment> */
class AppointmentFactory extends Factory
{
    protected $model = Appointment::class;

    public function definition(): array
    {
        return [
            'subject_id' => Subject::factory(),
            'contact_id' => fn (array $attributes) => Subject::findOrFail((int) $attributes['subject_id'])->contact_id,
            'professional_id' => Professional::factory(),
            'service_id' => Service::factory(),
            'starts_at' => now()->addDays(3)->startOfHour(),
            'ends_at' => now()->addDays(3)->startOfHour()->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
            'source' => AppointmentSource::Panel,
        ];
    }
}
