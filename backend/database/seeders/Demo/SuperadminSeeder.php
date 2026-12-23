<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Seeders\Demo;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class SuperadminSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(['email' => 'admin@example.com'], [
            'name' => 'Administración de la plataforma',
            'password' => DemoTenantSeeder::PASSWORD,
            'role' => UserRole::Superadmin,
        ]);
    }
}
