<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Seeders;

use Database\Seeders\Demo\BeautySalonSeeder;
use Database\Seeders\Demo\SuperadminSeeder;
use Database\Seeders\Demo\VeterinarySeeder;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Demo data only: every name, phone and record is synthetic. Running it twice changes nothing. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data has a public password: it cannot be loaded with APP_ENV=production.');
        }

        $this->call([SuperadminSeeder::class, VeterinarySeeder::class, BeautySalonSeeder::class]);
    }
}
