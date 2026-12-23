<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature\Agent;

use App\Domain\Clinical\RecordShareService;
use App\Enums\ShareChannel;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\ClinicalRecord;
use App\Models\ClinicalRecordAddendum;
use App\Models\KnowledgeDocument;
use App\Models\Subject;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/** Calls every GET route of the agent API with a subject whose clinical fields hold a marker text. */
class AgentApiNeverExposesClinicalContentTest extends TestCase
{
    private const MARKER = 'RESERVADO';

    public function test_no_get_route_returns_clinical_content(): void
    {
        $tenant = $this->actingInTenant($this->makeTenant());
        $vet = $this->makeUser($tenant, UserRole::Vet);
        $subject = Subject::factory()->create();
        $record = ClinicalRecord::factory()->signed()->create([
            'subject_id' => $subject->id, 'author_user_id' => $vet->id, 'occurred_at' => '2026-01-15 15:00:00+00',
            'reason_for_visit' => 'MOTIVO-RESERVADO', 'anamnesis' => 'ANAMNESIS-RESERVADO', 'observations' => 'OBS-RESERVADO',
        ]);
        ClinicalRecordAddendum::create(['clinical_record_id' => $record->id, 'author_user_id' => $vet->id, 'content' => 'ADENDA-RESERVADO']);
        $appointment = Appointment::factory()->create(['subject_id' => $subject->id, 'notes' => 'NOTA-RESERVADO']);
        KnowledgeDocument::factory()->create();
        $share = app(RecordShareService::class)->request($subject, $subject->contact, ['recipient_name' => 'X', 'recipient_email' => 'x@example.com', 'evidence' => 'Sí'], ShareChannel::Whatsapp);
        $this->asAgent($tenant);

        $values = ['provider' => 'chatwoot', 'inbox' => '7', 'phone' => $subject->contact->phone, 'contact' => $subject->contact_id, 'subject' => $subject->id, 'shareRequest' => $share->id];
        $this->artisan('channel:link', ['tenant' => $subject->tenant->slug, 'inbox' => '7'])->assertSuccessful();
        $routes = collect(Router::getRoutes()->getRoutes())->filter(fn (Route $r) => str_starts_with($r->uri(), 'api/agent') && in_array('GET', $r->methods(), true));
        $this->assertGreaterThanOrEqual(7, $routes->count());

        foreach ($routes as $route) {
            $uri = preg_replace_callback('/\{(\w+)\}/', fn (array $m) => (string) $values[$m[1]], $route->uri());
            $response = $this->getJson("/{$uri}?contact_id={$subject->contact_id}&service_id={$appointment->service_id}")->assertOk();
            $this->assertStringNotContainsString(self::MARKER, (string) $response->getContent(), "{$route->uri()} exposes clinical content");
        }

        $this->getJson("/api/agent/subjects/{$subject->id}/summary?contact_id={$subject->contact_id}")
            ->assertExactJson(['id' => $subject->id, 'name' => $subject->name, 'vaccinations' => [], 'last_visit_date' => '2026-01-15']);
    }

    public function test_no_agent_route_mentions_clinical_records(): void
    {
        foreach (Router::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/')) {
                $this->assertStringNotContainsString('clinical', $route->uri());
            }
        }
    }
}
