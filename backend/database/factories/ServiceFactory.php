<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Factories;

use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Service> */
class ServiceFactory extends Factory
{
    protected $model = Service::class;

    public function definition(): array
    {
        return [
            'name' => 'Servicio '.fake()->unique()->numberBetween(1, 99999),
            'duration_minutes' => 30,
            'buffer_minutes' => 0,
            'price' => 50000,
        ];
    }
}
