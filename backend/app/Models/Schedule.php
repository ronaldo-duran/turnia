<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $professional_id
 * @property int $weekday
 * @property string $start_time
 * @property string $end_time
 * @property-read Professional $professional
 */
class Schedule extends TenantModel
{
    protected $fillable = ['professional_id', 'weekday', 'start_time', 'end_time'];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
        ];
    }

    /** @return BelongsTo<Professional, $this> */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }
}
