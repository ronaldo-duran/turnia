<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

use App\Enums\ServiceRecordType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $subject_id
 * @property int $professional_id
 * @property int|null $appointment_id
 * @property CarbonImmutable $occurred_at
 * @property ServiceRecordType $type
 * @property string $summary
 * @property array<string, mixed> $data
 * @property-read Subject $subject
 * @property-read Professional $professional
 * @property-read Appointment|null $appointment
 */
class ServiceRecord extends TenantModel
{
    protected $fillable = ['subject_id', 'professional_id', 'appointment_id', 'occurred_at', 'type', 'summary', 'data'];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'type' => ServiceRecordType::class,
            'data' => 'array',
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

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
