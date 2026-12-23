<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Scopes every query to the current tenant and stamps tenant_id on creation.
 * tenant_id can never be changed or set to another tenant.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::saving(function (Model $model): void {
            $tenantId = app(TenantContext::class)->require()->getKey();
            $model->setAttribute('tenant_id', $model->getAttribute('tenant_id') ?? $tenantId);

            if ((int) $model->getAttribute('tenant_id') !== $tenantId || ($model->exists && $model->isDirty('tenant_id'))) {
                throw new LogicException('Cross-tenant write blocked.');
            }
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
