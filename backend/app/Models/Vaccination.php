<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $subject_id
 * @property int|null $professional_id
 * @property string $vaccine_name
 * @property CarbonImmutable $applied_at
 * @property CarbonImmutable|null $next_due_at
 * @property string|null $lot
 * @property-read Subject $subject
 * @property-read Professional|null $professional
 */
class Vaccination extends TenantModel
{
    protected $fillable = ['subject_id', 'professional_id', 'vaccine_name', 'applied_at', 'next_due_at', 'lot'];

    protected function casts(): array
    {
        return [
            'applied_at' => 'immutable_date',
            'next_due_at' => 'immutable_date',
        ];
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<Professional, $this> */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }
}
