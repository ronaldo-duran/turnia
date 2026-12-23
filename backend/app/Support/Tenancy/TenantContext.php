<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Support\Tenancy;

use App\Models\Tenant;

/** Holds the tenant of the current request, job or command. */
final class TenantContext
{
    private ?Tenant $tenant = null;

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    /** @throws TenantNotResolved */
    public function require(): Tenant
    {
        return $this->tenant ?? throw new TenantNotResolved;
    }

    /**
     * @template T
     *
     * @param  callable(Tenant): T  $callback
     * @return T
     */
    public function run(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->tenant;
        $this->tenant = $tenant;

        try {
            return $callback($tenant);
        } finally {
            $this->tenant = $previous;
        }
    }
}
