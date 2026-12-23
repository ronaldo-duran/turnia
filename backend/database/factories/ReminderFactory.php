<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Factories;

use App\Enums\ReminderStatus;
use App\Models\Reminder;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Reminder> */
class ReminderFactory extends Factory
{
    protected $model = Reminder::class;

    public function definition(): array
    {
        return [
            'subject_id' => Subject::factory(),
            'due_date' => now()->addWeek(),
            'type' => 'control',
            'description' => 'Control general',
            'status' => ReminderStatus::Pending,
        ];
    }
}
