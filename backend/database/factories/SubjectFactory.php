<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Factories;

use App\Enums\SubjectType;
use App\Models\Contact;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Subject> */
class SubjectFactory extends Factory
{
    protected $model = Subject::class;

    public function definition(): array
    {
        return [
            'contact_id' => Contact::factory(),
            'type' => SubjectType::Pet,
            'name' => fake()->firstName(),
            'attributes' => ['species' => 'perro'],
        ];
    }
}
