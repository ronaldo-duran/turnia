<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

use App\Domain\Clinical\SignedRecordIsImmutable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Clinical history entry. Once signed it is append-only: see the PostgreSQL triggers in its migration.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $subject_id
 * @property int|null $appointment_id
 * @property int $author_user_id
 * @property CarbonImmutable $occurred_at
 * @property string $reason_for_visit
 * @property string|null $anamnesis
 * @property array<string, mixed> $physical_exam
 * @property string|null $diagnosis
 * @property string|null $treatment_plan
 * @property list<array<string, string>> $prescriptions
 * @property string|null $observations
 * @property CarbonImmutable|null $signed_at
 * @property-read Subject $subject
 * @property-read Appointment|null $appointment
 * @property-read User $author
 */
class ClinicalRecord extends TenantModel
{
    protected $fillable = ['subject_id', 'appointment_id', 'author_user_id', 'occurred_at', 'reason_for_visit', 'anamnesis', 'physical_exam', 'diagnosis', 'treatment_plan', 'prescriptions', 'observations', 'signed_at'];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'physical_exam' => 'array',
            'prescriptions' => 'array',
            'signed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    /** @return HasMany<ClinicalRecordAddendum, $this> */
    public function addenda(): HasMany
    {
        return $this->hasMany(ClinicalRecordAddendum::class);
    }

    protected static function booted(): void
    {
        $guard = function (self $record): void {
            if ($record->getOriginal('signed_at') !== null) {
                throw new SignedRecordIsImmutable;
            }
        };

        static::updating($guard);
        static::deleting($guard);
    }

    public function isSigned(): bool
    {
        return $this->signed_at !== null;
    }
}
