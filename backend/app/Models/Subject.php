<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

use App\Enums\SubjectType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $contact_id
 * @property SubjectType $type
 * @property string $name
 * @property CarbonImmutable|null $birthdate
 * @property array<string, mixed> $attributes
 * @property-read Contact $contact
 */
class Subject extends TenantModel
{
    protected $fillable = ['contact_id', 'type', 'name', 'birthdate', 'attributes'];

    protected function casts(): array
    {
        return [
            'type' => SubjectType::class,
            'birthdate' => 'immutable_date',
            'attributes' => 'array',
        ];
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** @return HasMany<ServiceRecord, $this> */
    public function serviceRecords(): HasMany
    {
        return $this->hasMany(ServiceRecord::class);
    }

    /** @return HasMany<Vaccination, $this> */
    public function vaccinations(): HasMany
    {
        return $this->hasMany(Vaccination::class);
    }

    /** @return HasMany<Reminder, $this> */
    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    /**
     * The column is called "attributes", which Eloquent also uses internally; read it through here.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return $this->getAttribute('attributes') ?? [];
    }
}
