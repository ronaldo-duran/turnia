<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;

/** The superadmin manages tenants, but has no access to any tenant's data. */
final class TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperadmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperadmin();
    }

    public function update(User $user, Tenant $tenant): bool
    {
        return $user->isSuperadmin();
    }

    public function delete(User $user, Tenant $tenant): bool
    {
        return $user->isSuperadmin();
    }
}
