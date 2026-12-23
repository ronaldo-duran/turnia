<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Base for every tenant-owned model.
 *
 * @property int $tenant_id
 * @property-read Tenant $tenant
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
abstract class TenantModel extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    /** Store the UTC offset, so a Carbon in the tenant's time zone is saved correctly. */
    protected $dateFormat = 'Y-m-d H:i:sP';
}
