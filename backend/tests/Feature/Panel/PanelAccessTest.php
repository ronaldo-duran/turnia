<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature\Panel;

use App\Domain\Clinical\RecordShareService;
use App\Enums\ShareChannel;
use App\Enums\UserRole;
use App\Enums\Vertical;
use App\Models\Appointment;
use App\Models\ClinicalRecord;
use App\Models\Contact;
use App\Models\Handoff;
use App\Models\KnowledgeDocument;
use App\Models\Professional;
use App\Models\Reminder;
use App\Models\Service;
use App\Models\ServiceRecord;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TimeOff;
use App\Models\User;
use App\Models\Vaccination;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Walks every GET page of the panel with each role. */
class PanelAccessTest extends TestCase
{
    private const OWNER_ONLY = ['services.create', 'services.edit', 'professionals.create', 'professionals.edit', 'knowledge.create', 'knowledge.edit', 'users.index', 'users.create', 'users.edit'];

    private const CLINICAL_READ = ['clinical.index', 'clinical.pdf', 'clinical.access-log', 'clinical.show', 'shares.index', 'shares.pdf'];

    private const VET_ONLY = ['clinical.create', 'clinical.edit'];

    /** @return array<string, int> Route parameter => id, for a tenant with one row of everything */
    private function fixtures(Tenant $tenant, User $vet): array
    {
        return $this->inTenant($tenant, function () use ($vet) {
            $subject = Subject::factory()->create();
            $professional = Professional::factory()->create();
            $service = Service::factory()->create();
            Appointment::factory()->create(['subject_id' => $subject->id, 'professional_id' => $professional->id, 'service_id' => $service->id]);
            ServiceRecord::factory()->create(['subject_id' => $subject->id, 'professional_id' => $professional->id, 'data' => ['formula' => '7.1']]);
            Vaccination::factory()->create(['subject_id' => $subject->id]);
            Reminder::factory()->create(['subject_id' => $subject->id]);
            Handoff::factory()->create();
            TimeOff::factory()->create(['professional_id' => $professional->id]);
            ClinicalRecord::factory()->signed()->create(['subject_id' => $subject->id, 'author_user_id' => $vet->id]);
            $sharing = app(RecordShareService::class);
            $share = $sharing->request($subject, $subject->contact, ['recipient_name' => 'X', 'recipient_email' => 'x@example.com', 'evidence' => 'Sí'], ShareChannel::Panel);
            $sharing->approve($vet, $share);

            return [
                'service' => $service->id, 'professional' => $professional->id, 'contact' => $subject->contact_id, 'subject' => $subject->id,
                'knowledge' => KnowledgeDocument::factory()->create()->id, 'user' => $vet->id, 'share' => $share->id,
                'record' => ClinicalRecord::factory()->create(['subject_id' => $subject->id, 'author_user_id' => $vet->id])->id,
            ];
        });
    }

    /** @return iterable<string, array{UserRole}> */
    public static function roles(): iterable
    {
        foreach (UserRole::tenantRoles() as $role) {
            yield $role->value => [$role];
        }
    }

    #[DataProvider('roles')]
    public function test_every_page_allows_exactly_the_expected_roles(UserRole $role): void
    {
        $tenant = $this->makeTenant();
        $vet = $this->makeUser($tenant, UserRole::Vet);
        $ids = $this->fixtures($tenant, $vet);
        $user = $role === UserRole::Vet ? $vet : $this->makeUser($tenant, $role);

        foreach ($this->pages() as $name => $route) {
            $allowed = match (true) {
                in_array($name, self::OWNER_ONLY, true) => $role === UserRole::Owner,
                in_array($name, self::CLINICAL_READ, true) => in_array($role, [UserRole::Owner, UserRole::Vet], true),
                in_array($name, self::VET_ONLY, true) => $role === UserRole::Vet,
                default => true,
            };
            $response = $this->actingAs($user)->get($this->url($route, $ids));
            $this->assertSame($allowed ? 200 : 403, $response->getStatusCode(), "{$name} as {$role->value}");
            if (! in_array($role, [UserRole::Owner, UserRole::Vet], true)) {
                $this->assertStringNotContainsString('RESERVADO', (string) $response->getContent(), $name);
            }
        }
    }

    public function test_pages_of_another_tenant_are_not_found(): void
    {
        $other = $this->makeTenant();
        $ids = $this->fixtures($other, $this->makeUser($other, UserRole::Vet));
        $tenant = $this->makeTenant();
        $owner = $this->makeUser($tenant, UserRole::Owner);

        foreach ($this->pages() as $name => $route) {
            if (str_contains($route->uri(), '{')) {
                $status = $this->actingAs($owner)->get($this->url($route, $ids))->getStatusCode();
                // Users are not globally scoped, so the policy answers instead of the scope.
                $this->assertSame($name === 'users.edit' ? 403 : 404, $status, $name);
            }
        }
    }

    public function test_guests_go_to_login_and_the_superadmin_has_no_panel(): void
    {
        $this->get('/panel')->assertRedirect('/login');
        $this->actingAs($this->makeUser(null, UserRole::Superadmin))->get('/panel')->assertForbidden();
    }

    public function test_labels_follow_the_vertical_and_the_salon_has_no_clinical_pages(): void
    {
        $vet = $this->makeUser($this->makeTenant(), UserRole::Owner);
        $this->actingAs($vet)->get('/panel')->assertSee('Mascotas')->assertSee('Vacunas')->assertSee('Solicitudes de envío');

        $salon = $this->makeTenant(['vertical' => Vertical::BeautySalon]);
        $owner = $this->makeUser($salon, UserRole::Owner);
        $this->actingAs($owner)->get('/panel')->assertSee('Clientes')->assertSee('Historial de servicios')->assertDontSee('Vacunas')->assertDontSee('Solicitudes de envío');
        $subject = $this->inTenant($salon, fn () => Subject::factory()->create(['contact_id' => Contact::factory()]));
        $this->get("/panel/subjects/{$subject->id}/clinical")->assertForbidden();
    }

    /** @return array<string, Route> */
    private function pages(): array
    {
        $pages = [];
        foreach (Router::getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();
            if (str_starts_with($name, 'panel.') && in_array('GET', $route->methods(), true) && ! in_array($name, ['panel.appointments.events', 'panel.appointments.slots'], true)) {
                $pages[substr($name, 6)] = $route;
            }
        }
        $this->assertGreaterThan(25, count($pages));

        return $pages;
    }

    /** @param array<string, int> $ids */
    private function url(Route $route, array $ids): string
    {
        return '/'.preg_replace_callback('/\{(\w+)\}/', fn (array $m) => (string) $ids[$m[1]], $route->uri());
    }
}
