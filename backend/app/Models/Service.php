<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string|null $description
 * @property int $duration_minutes
 * @property int $buffer_minutes
 * @property string $price
 * @property bool $active
 */
class Service extends TenantModel
{
    protected $fillable = ['name', 'description', 'duration_minutes', 'buffer_minutes', 'price', 'active'];

    protected $attributes = ['active' => true, 'buffer_minutes' => 0];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'duration_minutes' => 'integer',
            'buffer_minutes' => 'integer',
            'price' => 'decimal:2',
        ];
    }

    /** @return BelongsToMany<Professional, $this> */
    public function professionals(): BelongsToMany
    {
        return $this->belongsToMany(Professional::class, 'professional_service')->withPivotValue('tenant_id', app(TenantContext::class)->require()->id);
    }
}
