<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests;

use App\Enums\UserRole;
use App\Models\ServiceAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** @param array<string, mixed> $attributes */
    protected function makeTenant(array $attributes = []): Tenant
    {
        return Tenant::factory()->create($attributes);
    }

    /** Set the current tenant for the rest of the test. */
    protected function actingInTenant(Tenant $tenant): Tenant
    {
        app(TenantContext::class)->set($tenant);

        return $tenant;
    }

    protected function makeUser(?Tenant $tenant, UserRole $role): User
    {
        $user = User::factory()->make(['role' => $role])->forceFill(['tenant_id' => $tenant?->id]);
        $user->save();

        return $user;
    }

    /** Authenticate as the agent, for one tenant. */
    protected function asAgent(Tenant $tenant, ?Tenant $restrictedTo = null): static
    {
        $account = ServiceAccount::create(['name' => 'agent-'.uniqid(), 'tenant_id' => $restrictedTo?->id]);

        return $this->withToken($account->createToken('test', [ServiceAccount::ABILITY])->plainTextToken)
            ->withHeader('X-Tenant', $tenant->slug)
            ->withHeader('Accept', 'application/json');
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function inTenant(Tenant $tenant, callable $callback): mixed
    {
        return app(TenantContext::class)->run($tenant, $callback);
    }
}
