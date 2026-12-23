<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature\Agent;

use App\Models\Contact;
use App\Models\ServiceAccount;
use App\Models\Tenant;
use Tests\TestCase;

class AgentAuthenticationTest extends TestCase
{
    public function test_a_token_is_required(): void
    {
        $tenant = $this->makeTenant();

        $this->withHeader('X-Tenant', $tenant->slug)->getJson('/api/agent/tenant-context')
            ->assertUnauthorized()->assertJsonPath('error', 'unauthenticated');
    }

    public function test_the_tenant_header_is_required_and_must_exist(): void
    {
        $tenant = $this->makeTenant();

        $this->asAgent($tenant)->withoutHeader('X-Tenant')->getJson('/api/agent/tenant-context')->assertBadRequest();
        $this->withHeader('X-Tenant', 'unknown')->getJson('/api/agent/tenant-context')->assertForbidden();
    }

    public function test_a_restricted_token_only_works_for_its_tenant(): void
    {
        [$a, $b] = Tenant::factory()->count(2)->create();

        $this->asAgent($a, restrictedTo: $a)->getJson('/api/agent/tenant-context')->assertOk()->assertJsonPath('slug', $a->slug);
        $this->withHeader('X-Tenant', $b->slug)->getJson('/api/agent/tenant-context')->assertForbidden();
    }

    public function test_a_token_without_the_agent_ability_is_rejected(): void
    {
        $tenant = $this->makeTenant();
        $token = ServiceAccount::create(['name' => 'other'])->createToken('x', ['something-else'])->plainTextToken;

        $this->withToken($token)->withHeader('X-Tenant', $tenant->slug)->getJson('/api/agent/tenant-context')->assertForbidden();
    }

    public function test_the_header_decides_which_tenant_data_is_visible(): void
    {
        [$a, $b] = Tenant::factory()->count(2)->create();
        $this->inTenant($a, fn () => Contact::factory()->create(['phone' => '+573995550001', 'name' => 'Contact of A']));

        $this->asAgent($a)->getJson('/api/agent/contacts/by-phone/+573995550001')->assertOk()->assertJsonPath('name', 'Contact of A');
        $this->withHeader('X-Tenant', $b->slug)->getJson('/api/agent/contacts/by-phone/+573995550001')->assertNotFound()->assertJsonPath('error', 'not_found');
    }

    public function test_the_command_registers_the_token_from_the_environment(): void
    {
        $tenant = $this->makeTenant();
        config(['services.agent.token' => $token = str_repeat('t', 40)]);

        $this->artisan('agent:token --from-env')->assertSuccessful();
        $this->artisan('agent:token --from-env')->assertSuccessful();

        $this->assertSame(1, ServiceAccount::count());
        $this->withToken($token)->withHeader('X-Tenant', $tenant->slug)->getJson('/api/agent/tenant-context')->assertOk();

        config(['services.agent.token' => 'short']);
        $this->artisan('agent:token --from-env')->assertFailed();
    }
}
