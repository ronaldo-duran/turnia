<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature\Agent;

use App\Enums\AppointmentStatus;
use App\Enums\ReminderStatus;
use App\Enums\ServiceRecordType;
use App\Enums\SubjectType;
use App\Enums\Vertical;
use App\Models\Appointment;
use App\Models\Contact;
use App\Models\Handoff;
use App\Models\KnowledgeDocument;
use App\Models\Professional;
use App\Models\Reminder;
use App\Models\Service;
use App\Models\ServiceRecord;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\Vaccination;
use Carbon\CarbonImmutable;
use Tests\Feature\Scheduling\BuildsSchedules;
use Tests\TestCase;

class AgentApiTest extends TestCase
{
    use BuildsSchedules;

    private Tenant $tenant;

    private Service $service;

    private Professional $professional;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-03-02 12:00:00');
        $this->tenant = $this->actingInTenant($this->makeTenant());
        $this->service = Service::factory()->create(['duration_minutes' => 30, 'price' => 60000]);
        $this->professional = $this->professionalFor($this->service, array_fill(1, 7, [['08:00', '18:00']]));
        $this->subject = Subject::factory()->create(['name' => 'Nala']);
        $this->asAgent($this->tenant);
    }

    /** @return array<string, mixed> */
    private function bookingPayload(string $startsAt = '2026-03-04T09:00:00-05:00'): array
    {
        return [
            'contact_id' => $this->subject->contact_id, 'subject_id' => $this->subject->id,
            'service_id' => $this->service->id, 'professional_id' => $this->professional->id, 'starts_at' => $startsAt,
        ];
    }

    public function test_tenant_context(): void
    {
        Service::factory()->create(['active' => false]);

        $this->getJson('/api/agent/tenant-context')->assertOk()
            ->assertJson(['name' => $this->tenant->name, 'vertical' => 'veterinary', 'today' => '2026-03-02', 'subject_label' => ['singular' => 'mascota']])
            ->assertJsonCount(1, 'services')
            ->assertJsonPath('services.0.price', 60000)
            ->assertJsonPath('professionals.0.service_ids', [$this->service->id]);
    }

    public function test_contact_lookup_accepts_phones_with_or_without_plus(): void
    {
        $phone = $this->subject->contact->phone;

        foreach ([$phone, ltrim($phone, '+')] as $variant) {
            $this->getJson("/api/agent/contacts/by-phone/{$variant}")->assertOk()->assertJsonPath('subjects.0.name', 'Nala');
        }
        $this->getJson('/api/agent/contacts/by-phone/+573995559999')->assertNotFound();
        $this->getJson('/api/agent/contacts/by-phone/abc')->assertNotFound();
    }

    public function test_registering_a_contact_is_idempotent_and_never_overwrites(): void
    {
        $this->postJson('/api/agent/contacts', ['name' => 'Ana', 'phone' => '57 399 555 0101'])->assertCreated()->assertJsonPath('phone', '+573995550101');
        $this->postJson('/api/agent/contacts', ['name' => 'Otro nombre', 'phone' => '+573995550101'])->assertOk()->assertJsonPath('name', 'Ana');
        $this->postJson('/api/agent/contacts', ['name' => 'Ana', 'phone' => '123'])->assertUnprocessable()->assertJsonPath('error', 'validation');
    }

    public function test_registering_a_subject_only_allows_the_types_of_the_tenant(): void
    {
        $contact = Contact::factory()->create();

        $this->postJson('/api/agent/subjects', ['contact_id' => $contact->id, 'type' => 'pet', 'name' => 'Milo', 'species' => 'gato'])
            ->assertCreated()->assertJson(['name' => 'Milo', 'species' => 'gato']);
        $this->postJson('/api/agent/subjects', ['contact_id' => $contact->id, 'type' => 'self', 'name' => 'Ana'])->assertUnprocessable();
    }

    public function test_availability(): void
    {
        $this->getJson("/api/agent/availability?service_id={$this->service->id}&date=2026-03-04&part_of_day=afternoon&limit=2")->assertOk()
            ->assertJsonCount(2, 'slots')
            ->assertJsonPath('slots.0.starts_at', '2026-03-04T12:00:00-05:00')
            ->assertJsonPath('slots.0.label', 'miércoles 4 de marzo, 12:00 p. m.')
            ->assertJsonPath('slots.0.professional.id', $this->professional->id);
        $this->getJson('/api/agent/availability?service_id=999999')->assertNotFound();
        $this->getJson("/api/agent/availability?service_id={$this->service->id}&date=mañana")->assertUnprocessable();
    }

    public function test_the_full_life_of_an_appointment(): void
    {
        $id = $this->postJson('/api/agent/appointments', $this->bookingPayload())->assertCreated()
            ->assertJson(['status' => 'pending_confirmation', 'starts_at' => '2026-03-04T09:00:00-05:00', 'label' => 'miércoles 4 de marzo, 9:00 a. m.'])
            ->json('id');
        $owner = ['contact_id' => $this->subject->contact_id];

        $this->postJson("/api/agent/appointments/{$id}/confirm", $owner)->assertOk()->assertJsonPath('status', 'confirmed');
        $this->postJson("/api/agent/appointments/{$id}/reschedule", $owner + ['starts_at' => '2026-03-05T15:00:00-05:00'])->assertOk()->assertJsonPath('starts_at', '2026-03-05T15:00:00-05:00');
        $this->getJson("/api/agent/contacts/{$this->subject->contact_id}/appointments?upcoming=1")->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $id);
        $this->postJson("/api/agent/appointments/{$id}/cancel", $owner + ['reason' => 'Viaje'])->assertOk()->assertJsonPath('status', 'cancelled');
        $this->getJson("/api/agent/contacts/{$this->subject->contact_id}/appointments?upcoming=1")->assertOk()->assertJsonCount(0);
    }

    public function test_a_taken_slot_returns_a_code_the_agent_can_act_on(): void
    {
        $this->postJson('/api/agent/appointments', $this->bookingPayload())->assertCreated();

        $this->postJson('/api/agent/appointments', $this->bookingPayload())->assertConflict()->assertJsonPath('error', 'slot_unavailable');
        $this->assertSame(1, Appointment::count());
    }

    public function test_the_cancellation_policy_is_enforced(): void
    {
        $id = $this->postJson('/api/agent/appointments', $this->bookingPayload('2026-03-02T15:00:00-05:00'))->assertCreated()->json('id');

        $this->postJson("/api/agent/appointments/{$id}/cancel", ['contact_id' => $this->subject->contact_id])
            ->assertConflict()->assertJsonPath('error', 'cancellation_policy');
    }

    public function test_a_contact_cannot_touch_what_belongs_to_another_contact(): void
    {
        $stranger = Contact::factory()->create();
        $appointment = Appointment::factory()->create(['subject_id' => $this->subject->id, 'professional_id' => $this->professional->id, 'service_id' => $this->service->id]);
        $as = ['contact_id' => $stranger->id];

        $this->getJson("/api/agent/subjects/{$this->subject->id}/summary?contact_id={$stranger->id}")->assertNotFound();
        $this->getJson("/api/agent/subjects/{$this->subject->id}/reminders?contact_id={$stranger->id}")->assertNotFound();
        $this->postJson('/api/agent/appointments', $as + $this->bookingPayload())->assertNotFound();
        $this->postJson("/api/agent/appointments/{$appointment->id}/confirm", $as)->assertNotFound();
        $this->postJson("/api/agent/appointments/{$appointment->id}/cancel", $as)->assertNotFound();
        $this->postJson("/api/agent/appointments/{$appointment->id}/reschedule", $as + ['starts_at' => '2026-03-05T15:00:00-05:00'])->assertNotFound();
        $this->postJson("/api/agent/subjects/{$this->subject->id}/record-share-requests", $as + ['recipient_name' => 'X', 'recipient_email' => 'x@example.com', 'authorization_text' => 'Sí'])->assertNotFound();
        $this->assertSame(AppointmentStatus::Confirmed, $appointment->fresh()?->status);
    }

    public function test_contact_id_is_mandatory_for_subject_data(): void
    {
        $this->getJson("/api/agent/subjects/{$this->subject->id}/summary")->assertUnprocessable();
        $this->getJson("/api/agent/subjects/{$this->subject->id}/reminders")->assertUnprocessable();
    }

    public function test_rows_of_another_tenant_do_not_exist(): void
    {
        $other = $this->makeTenant();
        [$subject, $service] = $this->inTenant($other, fn () => [Subject::factory()->create(), Service::factory()->create()]);

        $this->getJson("/api/agent/subjects/{$subject->id}/summary?contact_id={$subject->contact_id}")->assertNotFound();
        $this->getJson("/api/agent/contacts/{$subject->contact_id}/appointments")->assertNotFound();
        $this->getJson("/api/agent/availability?service_id={$service->id}")->assertNotFound();
        $this->postJson('/api/agent/appointments', ['service_id' => $service->id] + $this->bookingPayload())->assertNotFound();
        $this->postJson('/api/agent/subjects', ['contact_id' => $subject->contact_id, 'type' => 'pet', 'name' => 'X'])->assertNotFound();
    }

    public function test_veterinary_summary_has_vaccinations_and_salon_summary_has_services(): void
    {
        Vaccination::factory()->create(['subject_id' => $this->subject->id, 'vaccine_name' => 'Rabia', 'next_due_at' => '2026-04-01']);
        $this->getJson("/api/agent/subjects/{$this->subject->id}/summary?contact_id={$this->subject->contact_id}")->assertOk()
            ->assertJsonPath('vaccinations.0.vaccine', 'Rabia')->assertJsonPath('vaccinations.0.next_due_at', '2026-04-01')
            ->assertJsonPath('last_visit_date', null)->assertJsonMissingPath('services');

        $salon = $this->actingInTenant($this->makeTenant(['vertical' => Vertical::BeautySalon]));
        $client = Subject::factory()->create(['type' => SubjectType::Oneself]);
        ServiceRecord::factory()->create(['subject_id' => $client->id, 'summary' => 'Color', 'data' => ['formula' => '7.1']]);
        ServiceRecord::factory()->create(['subject_id' => $client->id, 'summary' => 'Nota interna', 'type' => ServiceRecordType::Note, 'occurred_at' => now()]);
        $this->asAgent($salon)->getJson("/api/agent/subjects/{$client->id}/summary?contact_id={$client->contact_id}")->assertOk()
            ->assertJsonPath('services.0.summary', 'Color')->assertJsonMissingPath('vaccinations');
    }

    public function test_pending_reminders(): void
    {
        Reminder::factory()->create(['subject_id' => $this->subject->id, 'description' => 'Refuerzo']);
        Reminder::factory()->create(['subject_id' => $this->subject->id, 'status' => ReminderStatus::Done]);

        $this->getJson("/api/agent/subjects/{$this->subject->id}/reminders?contact_id={$this->subject->contact_id}")
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.description', 'Refuerzo');
    }

    public function test_record_share_request_and_status(): void
    {
        $url = "/api/agent/subjects/{$this->subject->id}/record-share-requests";
        $payload = ['contact_id' => $this->subject->contact_id, 'recipient_name' => 'Clínica de prueba', 'recipient_email' => 'clinica@example.com'];

        $this->postJson($url, $payload)->assertUnprocessable()->assertJsonStructure(['fields' => ['authorization_text']]);
        $id = $this->postJson($url, $payload + ['authorization_text' => 'Sí, autorizo'])->assertCreated()->assertJsonPath('status', 'requested')->json('id');
        $this->getJson("{$url}/{$id}?contact_id={$this->subject->contact_id}")->assertOk()->assertJsonPath('status', 'requested');
        $this->assertDatabaseHas('record_share_authorizations', ['id' => $id, 'evidence' => 'Sí, autorizo', 'channel' => 'whatsapp']);
    }

    public function test_record_sharing_does_not_exist_without_the_clinical_module(): void
    {
        $this->tenant->update(['settings' => ['clinical_records_enabled' => false]]);

        $this->postJson("/api/agent/subjects/{$this->subject->id}/record-share-requests", [
            'contact_id' => $this->subject->contact_id, 'recipient_name' => 'X', 'recipient_email' => 'x@example.com', 'authorization_text' => 'Sí',
        ])->assertNotFound();
    }

    public function test_knowledge_documents(): void
    {
        KnowledgeDocument::factory()->create(['title' => 'Precios']);
        $this->inTenant($this->makeTenant(), fn () => KnowledgeDocument::factory()->create());

        $this->getJson('/api/agent/knowledge-documents')->assertOk()->assertJsonCount(1)->assertJsonPath('0.title', 'Precios');
    }

    public function test_handoffs_work_for_registered_and_unknown_phones(): void
    {
        $this->postJson('/api/agent/handoffs', ['phone' => $this->subject->contact->phone, 'reason' => 'urgency', 'summary' => 'x', 'external_conversation_id' => '42'])->assertCreated()->assertJsonPath('status', 'open');
        $this->postJson('/api/agent/handoffs', ['phone' => '+573995559999', 'reason' => 'user_request', 'summary' => 'x'])->assertCreated();

        $this->assertSame([$this->subject->contact_id, null], Handoff::orderBy('id')->pluck('contact_id')->all());
    }
}
