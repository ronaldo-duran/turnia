<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature;

use App\Domain\Scheduling\AvailabilityService;
use App\Domain\Scheduling\SlotQuery;
use App\Enums\ShareAuthorizationStatus;
use App\Models\Appointment;
use App\Models\ClinicalRecord;
use App\Models\ClinicalRecordAddendum;
use App\Models\Contact;
use App\Models\KnowledgeDocument;
use App\Models\Professional;
use App\Models\RecordShareAuthorization;
use App\Models\Reminder;
use App\Models\Service;
use App\Models\ServiceRecord;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vaccination;
use Database\Seeders\DatabaseSeeder;
use RuntimeException;
use Tests\TestCase;

class DemoSeedTest extends TestCase
{
    public function test_both_tenants_are_complete_and_seeding_twice_changes_nothing(): void
    {
        $this->seed();
        $counts = fn () => [Tenant::count(), User::count()];
        $before = $counts();
        $this->seed();
        $this->assertSame($before, $counts());

        foreach (['vet-demo', 'salon-demo'] as $slug) {
            $this->inTenant(Tenant::where('slug', $slug)->sole(), function () {
                $this->assertSame([5, 3], [Service::count(), Professional::count()]);
                $this->assertContains(KnowledgeDocument::count(), [4, 5, 6]);
                $this->assertGreaterThan(20, Appointment::where('starts_at', '<', now())->count());
                $this->assertGreaterThan(5, Appointment::where('starts_at', '>', now())->count());
                $this->assertGreaterThan(0, ServiceRecord::count());
                $this->assertGreaterThan(0, Reminder::count());
                $this->assertSame(0, Contact::where('phone', 'not like', '+57399555%')->count());
                foreach (Service::all() as $service) {
                    $this->assertNotEmpty(app(AvailabilityService::class)->slots(new SlotQuery($service)), $service->name);
                }
            });
        }

        $this->inTenant(Tenant::where('slug', 'vet-demo')->sole(), function () {
            $this->assertGreaterThan(0, ClinicalRecord::whereNotNull('signed_at')->count());
            $this->assertGreaterThan(0, ClinicalRecordAddendum::count());
            $this->assertGreaterThan(0, Vaccination::count());
            $this->assertSame(ShareAuthorizationStatus::Requested, RecordShareAuthorization::sole()->status);
        });
    }

    public function test_demo_data_is_refused_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->expectException(RuntimeException::class);

        $this->app->make(DatabaseSeeder::class)->run();
    }
}
