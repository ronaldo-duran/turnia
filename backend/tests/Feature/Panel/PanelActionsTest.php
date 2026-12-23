<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature\Panel;

use App\Enums\AppointmentStatus;
use App\Enums\ShareAuthorizationStatus;
use App\Enums\UserRole;
use App\Mail\ClinicalHistoryShared;
use App\Models\Appointment;
use App\Models\ClinicalRecord;
use App\Models\Contact;
use App\Models\Professional;
use App\Models\RecordShareAuthorization;
use App\Models\Service;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Scheduling\BuildsSchedules;
use Tests\TestCase;

class PanelActionsTest extends TestCase
{
    use BuildsSchedules;

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-03-02 12:00:00');
        $this->tenant = $this->actingInTenant($this->makeTenant());
        $this->owner = $this->makeUser($this->tenant, UserRole::Owner);
    }

    public function test_login_and_logout(): void
    {
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])->assertRedirect(route('panel.dashboard'));
        $this->assertAuthenticatedAs($this->owner);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->owner->update(['active' => false]);
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])->assertSessionHasErrors('email');
    }

    public function test_login_is_rate_limited(): void
    {
        foreach (range(1, 5) as $_) {
            $this->post('/login', ['email' => 'x@example.com', 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'x@example.com', 'password' => 'wrong'])->assertTooManyRequests();
    }

    public function test_calendar_booking_moving_and_closing(): void
    {
        $service = Service::factory()->create(['duration_minutes' => 30]);
        $professional = $this->professionalFor($service, [2 => [['08:00', '12:00']]]);
        $subject = Subject::factory()->create();
        $this->actingAs($this->owner);

        $this->getJson("/panel/appointments/slots?service_id={$service->id}&date=2026-03-03")->assertOk()->assertJsonCount(8)->assertJsonPath('0.start', '2026-03-03T08:00:00');
        $payload = ['subject_id' => $subject->id, 'service_id' => $service->id, 'professional_id' => $professional->id, 'start' => '2026-03-03T09:00:00'];
        $id = $this->postJson('/panel/appointments', $payload)->assertCreated()->assertJsonPath('start', '2026-03-03T09:00:00')->json('id');
        $this->postJson('/panel/appointments', $payload)->assertConflict()->assertJsonPath('message', 'Ese horario ya no está disponible.');

        $this->patchJson("/panel/appointments/{$id}/move", ['start' => '2026-03-03T18:00:00'])->assertConflict();
        $this->patchJson("/panel/appointments/{$id}/move", ['start' => '2026-03-03T10:00:00'])->assertOk()->assertJsonPath('start', '2026-03-03T10:00:00');
        $this->getJson('/panel/appointments/events?start=2026-03-02T00:00:00Z&end=2026-03-09T00:00:00Z')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $id);

        $this->patchJson("/panel/appointments/{$id}/status", ['status' => 'completed'])->assertUnprocessable();
        CarbonImmutable::setTestNow('2026-03-03 16:00:00');
        $this->patchJson("/panel/appointments/{$id}/status", ['status' => 'completed'])->assertOk();
        $this->assertSame(AppointmentStatus::Completed, Appointment::sole()->status);
    }

    public function test_a_professional_is_saved_with_services_and_schedule(): void
    {
        $service = Service::factory()->create();
        $payload = ['name' => 'Laura', 'active' => 1, 'services' => [$service->id], 'schedules' => [
            ['weekday' => 1, 'start_time' => '08:00', 'end_time' => '12:00'], ['weekday' => 1, 'start_time' => '14:00', 'end_time' => '18:00'],
        ]];
        $this->actingAs($this->owner)->post('/panel/professionals', $payload)->assertRedirect(route('panel.professionals.index'))->assertSessionHasNoErrors();

        $professional = Professional::sole();
        $this->assertSame([1, 2], [$professional->services()->count(), $professional->schedules()->count()]);

        $payload['schedules'] = [['weekday' => 1, 'start_time' => '12:00', 'end_time' => '08:00']];
        $this->put("/panel/professionals/{$professional->id}", $payload)->assertSessionHasErrors('schedules.0.end_time');
        $this->assertSame(2, $professional->schedules()->count());
    }

    public function test_forms_reject_ids_of_another_tenant(): void
    {
        $foreign = $this->inTenant($this->makeTenant(), fn () => [Service::factory()->create()->id, Contact::factory()->create()->id]);
        $this->actingAs($this->owner);

        $this->post('/panel/professionals', ['name' => 'X', 'services' => [$foreign[0]]])->assertSessionHasErrors('services.0');
        $this->post('/panel/subjects', ['contact_id' => $foreign[1], 'type' => 'pet', 'name' => 'X'])->assertSessionHasErrors('contact_id');
    }

    public function test_contacts_and_subjects(): void
    {
        $this->actingAs($this->owner)->post('/panel/contacts', ['name' => 'Ana', 'phone' => '57 399 555 0101'])->assertSessionHasNoErrors();
        $contact = Contact::sole();
        $this->assertSame('+573995550101', $contact->phone);
        $this->post('/panel/contacts', ['name' => 'Otra', 'phone' => '+573995550101'])->assertSessionHasErrors('phone');

        $this->post('/panel/subjects', ['contact_id' => $contact->id, 'type' => 'pet', 'name' => 'Nala', 'attributes' => ['species' => 'gato', 'breed' => '']])->assertSessionHasNoErrors();
        $subject = Subject::sole();
        $this->assertSame(['species' => 'gato'], $subject->details());
        $this->getJson('/panel/subjects/lookup?q=nal')->assertOk()->assertJsonPath('0.id', $subject->id);
    }

    public function test_referenced_rows_are_not_deleted(): void
    {
        $appointment = Appointment::factory()->create();

        $this->actingAs($this->owner)->from('/panel/services')->delete("/panel/services/{$appointment->service_id}")
            ->assertRedirect('/panel/services')->assertSessionHas('error');
        $this->assertNotNull(Service::find($appointment->service_id));
    }

    public function test_service_records_vaccinations_and_reminders(): void
    {
        $subject = Subject::factory()->create();
        $professional = Professional::factory()->create();
        $this->actingAs($this->owner);

        $this->post("/panel/subjects/{$subject->id}/service-records", ['professional_id' => $professional->id, 'occurred_at' => '2026-03-01T10:00', 'type' => 'service', 'summary' => 'Baño', 'details' => 'Champú neutro'])->assertSessionHasNoErrors();
        $this->post("/panel/subjects/{$subject->id}/vaccinations", ['vaccine_name' => 'Rabia', 'applied_at' => '2026-03-01', 'next_due_at' => '2027-03-01'])->assertSessionHasNoErrors();
        $this->post("/panel/subjects/{$subject->id}/reminders", ['due_date' => '2026-04-01', 'type' => 'control', 'description' => 'Control'])->assertSessionHasNoErrors();

        $this->get("/panel/subjects/{$subject->id}")->assertSee('Champú neutro')->assertSee('Rabia')->assertSee('01/04/2026');
        $this->put('/panel/reminders/'.$subject->reminders()->sole()->id, ['status' => 'done'])->assertSessionHasNoErrors();
        $this->get('/panel/reminders')->assertDontSee('Marcar hecho');
    }

    public function test_reception_cannot_register_vaccinations(): void
    {
        $subject = Subject::factory()->create();

        $this->actingAs($this->makeUser($this->tenant, UserRole::Receptionist))
            ->post("/panel/subjects/{$subject->id}/vaccinations", ['vaccine_name' => 'Rabia', 'applied_at' => '2026-03-01'])->assertForbidden();
    }

    public function test_clinical_record_from_draft_to_addendum(): void
    {
        $subject = Subject::factory()->create();
        $vet = $this->makeUser($this->tenant, UserRole::Vet);
        $payload = ['occurred_at' => '2026-03-02T07:00', 'reason_for_visit' => 'Vómito', 'physical_exam' => ['weight_kg' => '12.4', 'heart_rate' => ''], 'prescriptions' => [['drug' => 'X', 'dose' => '1'], ['drug' => '']]];

        $this->actingAs($this->owner)->post("/panel/subjects/{$subject->id}/clinical", $payload)->assertForbidden();
        $this->actingAs($vet)->post("/panel/subjects/{$subject->id}/clinical", $payload + ['action' => 'sign'])->assertSessionHasErrors('diagnosis');
        $this->post("/panel/subjects/{$subject->id}/clinical", $payload + ['action' => 'draft'])->assertSessionHasNoErrors();
        $record = ClinicalRecord::sole();
        $this->assertEquals([['drug' => 'X', 'dose' => '1']], $record->prescriptions);
        $this->assertSame(['weight_kg' => '12.4'], $record->physical_exam);

        $this->put("/panel/clinical/{$record->id}", $payload + ['diagnosis' => 'Gastritis', 'action' => 'sign'])->assertSessionHasNoErrors();
        $this->assertTrue($record->fresh()?->isSigned());
        $this->from("/panel/clinical/{$record->id}")->put("/panel/clinical/{$record->id}", $payload + ['diagnosis' => 'Otro'])->assertSessionHas('error');
        $this->assertSame('Gastritis', $record->fresh()?->diagnosis);

        $this->post("/panel/clinical/{$record->id}/addenda", ['content' => 'Peso corregido'])->assertSessionHasNoErrors();
        $this->get("/panel/clinical/{$record->id}")->assertSee('Peso corregido');
        $this->get("/panel/subjects/{$subject->id}/clinical/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/panel/clinical/access-log')->assertSee('Exportación')->assertSee($vet->name);
    }

    public function test_share_request_inbox(): void
    {
        Mail::fake();
        $subject = Subject::factory()->create();
        $this->actingAs($this->owner)->post("/panel/subjects/{$subject->id}/record-shares", [
            'recipient_name' => 'Clínica de prueba', 'recipient_email' => 'clinica@example.com', 'scope' => 'full', 'evidence' => 'Lo autorizó en recepción',
        ])->assertSessionHasNoErrors();
        $share = RecordShareAuthorization::sole();

        $this->from('/panel/record-shares')->post("/panel/record-shares/{$share->id}/send")->assertSessionHas('error');
        $this->post("/panel/record-shares/{$share->id}/approve")->assertSessionHas('success');
        $this->get("/panel/record-shares/{$share->id}/pdf")->assertOk();
        $this->post("/panel/record-shares/{$share->id}/send")->assertSessionHas('success');

        Mail::assertSent(ClinicalHistoryShared::class);
        $this->assertSame(ShareAuthorizationStatus::Sent, $share->fresh()?->status);
    }

    public function test_the_owner_manages_the_team_but_cannot_lock_themselves_out(): void
    {
        $this->actingAs($this->owner)->post('/panel/users', ['name' => 'Vet', 'email' => 'vet@example.com', 'role' => 'vet', 'password' => 'long-password'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'vet@example.com', 'tenant_id' => $this->tenant->id]);
        $this->post('/panel/users', ['name' => 'X', 'email' => 'x@example.com', 'role' => 'superadmin', 'password' => 'long-password'])->assertSessionHasErrors('role');
        $this->put("/panel/users/{$this->owner->id}", ['name' => 'Yo', 'email' => $this->owner->email, 'role' => 'staff', 'active' => 1])->assertSessionHasErrors('role');
    }

    public function test_the_superadmin_manages_tenants(): void
    {
        $payload = [
            'name' => 'Nuevo', 'slug' => 'nuevo', 'vertical' => 'veterinary', 'timezone' => 'America/Bogota', 'subject_singular' => 'mascota', 'subject_plural' => 'mascotas',
            'subject_types' => ['pet'], 'min_booking_notice_hours' => 2, 'cancellation_policy_hours' => 12, 'slot_interval_minutes' => 30, 'agent_tone' => 'cercano',
            'handoff_keywords' => 'gerente, reclamo', 'clinical_records_enabled' => 1, 'owner_name' => 'Dueña', 'owner_email' => 'owner@example.com', 'owner_password' => 'long-password',
        ];
        $this->actingAs($this->owner)->get('/admin/tenants')->assertForbidden();
        $this->post('/admin/tenants', $payload)->assertForbidden();

        $this->actingAs($this->makeUser(null, UserRole::Superadmin))->post('/admin/tenants', $payload)->assertSessionHasNoErrors();
        $tenant = Tenant::where('slug', 'nuevo')->firstOrFail();
        $this->assertSame(['gerente', 'reclamo'], $tenant->config()->handoffKeywords());
        $this->assertTrue($tenant->hasClinicalRecords());
        $this->get('/admin/tenants')->assertSee('Nuevo');
        $this->get("/admin/tenants/{$tenant->id}/edit")->assertOk()->assertSee('gerente, reclamo');

        $this->put("/admin/tenants/{$tenant->id}", ['vertical' => 'beauty_salon'] + $payload)->assertSessionHasNoErrors();
        $this->assertFalse($tenant->fresh()?->hasClinicalRecords());
        $this->delete("/admin/tenants/{$tenant->id}")->assertSessionHas('success');
        Subject::factory()->create();
        $this->delete("/admin/tenants/{$this->tenant->id}")->assertSessionHas('error');
        $this->assertNotNull($this->tenant->fresh());
    }
}
