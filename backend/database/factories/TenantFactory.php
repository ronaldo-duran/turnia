<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Factories;

use App\Enums\Vertical;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Tenant> */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        return [
            'name' => 'Negocio '.fake()->unique()->numberBetween(1, 99999),
            'slug' => 'negocio-'.fake()->unique()->numberBetween(1, 99999),
            'vertical' => Vertical::Veterinary,
            'settings' => ['clinical_records_enabled' => true],
        ];
    }
}
