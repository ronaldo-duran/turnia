<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\Vertical;
use App\Models\Appointment;
use App\Models\Contact;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceRecord;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DomainModelTest extends TestCase
{
    public function test_local_times_are_stored_as_the_same_instant(): void
    {
        $this->actingInTenant($this->makeTenant());
        $local = CarbonImmutable::parse('2026-03-10 09:00', 'America/Bogota');

        $appointment = Appointment::factory()->create(['starts_at' => $local, 'ends_at' => $local->addMinutes(30)]);

        $this->assertTrue($appointment->fresh()?->starts_at->equalTo($local));
        $this->assertSame('14:00', DB::table('appointments')->selectRaw("to_char(starts_at at time zone 'UTC', 'HH24:MI') as t")->value('t'));
    }

    public function test_settings_fall_back_to_vertical_defaults(): void
    {
        $salon = $this->makeTenant(['vertical' => Vertical::BeautySalon, 'settings' => ['min_booking_notice_hours' => 5]]);

        $this->assertSame(5, $salon->config()->minBookingNoticeHours());
        $this->assertSame('cliente', $salon->config()->subjectSingular());
        $this->assertSame(['self'], $salon->config()->subjectTypes());
    }

    public function test_clinical_records_are_only_available_to_veterinary_tenants(): void
    {
        $this->assertTrue($this->makeTenant(['settings' => ['clinical_records_enabled' => true]])->hasClinicalRecords());
        $this->assertFalse($this->makeTenant(['settings' => []])->hasClinicalRecords());
        $this->assertFalse($this->makeTenant(['vertical' => Vertical::BeautySalon, 'settings' => ['clinical_records_enabled' => true]])->hasClinicalRecords());
    }

    public function test_phones_must_be_e164(): void
    {
        $this->actingInTenant($this->makeTenant());

        $this->expectException(QueryException::class);
        Contact::factory()->create(['phone' => '300 123']);
    }

    public function test_professional_service_pivot_carries_the_tenant(): void
    {
        $tenant = $this->actingInTenant($this->makeTenant());
        $professional = Professional::factory()->create();
        $professional->services()->attach(Service::factory()->create());

        $this->assertSame(1, $professional->services()->count());
        $this->assertTrue(Professional::whereHas('services')->exists());
        $this->assertCount(1, Professional::with('services')->sole()->services);
        $this->assertDatabaseHas('professional_service', ['tenant_id' => $tenant->id, 'professional_id' => $professional->id]);
    }

    /** @return iterable<string, array{UserRole, bool, bool, bool}> */
    public static function permissions(): iterable
    {
        yield 'owner' => [UserRole::Owner, true, true, true];
        yield 'vet' => [UserRole::Vet, false, true, true];
        yield 'staff' => [UserRole::Staff, false, true, true];
        yield 'receptionist' => [UserRole::Receptionist, false, true, false];
        yield 'superadmin' => [UserRole::Superadmin, false, false, false];
    }

    #[DataProvider('permissions')]
    public function test_role_permissions(UserRole $role, bool $services, bool $appointments, bool $serviceRecords): void
    {
        $gate = Gate::forUser($this->makeUser($role === UserRole::Superadmin ? null : $this->makeTenant(), $role));

        $this->assertSame($services, $gate->allows('create', Service::class));
        $this->assertSame($appointments, $gate->allows('create', Appointment::class));
        $this->assertSame($serviceRecords, $gate->allows('create', ServiceRecord::class));
        $this->assertSame($role === UserRole::Superadmin, $gate->allows('create', Tenant::class));
    }

    public function test_policies_reject_rows_of_another_tenant(): void
    {
        $service = $this->inTenant($this->makeTenant(), fn () => Service::factory()->create());

        $this->assertFalse(Gate::forUser($this->makeUser($this->makeTenant(), UserRole::Owner))->allows('update', $service));
    }
}
