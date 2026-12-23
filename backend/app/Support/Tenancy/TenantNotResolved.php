<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Support\Tenancy;

use LogicException;

/** Tenant data was queried without a tenant. Failing beats returning every tenant's rows. */
final class TenantNotResolved extends LogicException
{
    protected $message = 'No tenant is set for the current context.';
}
