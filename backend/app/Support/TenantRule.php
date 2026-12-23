<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Support;

use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final class TenantRule
{
    /** "exists" limited to the current tenant. The plain rule would accept other tenants' ids. */
    public static function exists(string $table): Exists
    {
        return Rule::exists($table, 'id')->where('tenant_id', app(TenantContext::class)->require()->id);
    }
}
