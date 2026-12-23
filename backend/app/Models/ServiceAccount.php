<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\Access\Authorizable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Non-human API client, such as the agent. It is not a User: it has no role and no panel access.
 *
 * @property int $id
 * @property string $name
 * @property int|null $tenant_id
 */
class ServiceAccount extends Model implements AuthenticatableContract
{
    use Authenticatable;
    use Authorizable;

    /** @use HasApiTokens<PersonalAccessToken> */
    use HasApiTokens;

    public const ABILITY = 'agent';

    protected $fillable = ['name', 'tenant_id'];

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function canActFor(Tenant $tenant): bool
    {
        return $this->tenant_id === null || $this->tenant_id === $tenant->id;
    }
}
