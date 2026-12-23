<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

use App\Enums\ReminderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $subject_id
 * @property CarbonImmutable $due_date
 * @property string $type
 * @property string $description
 * @property ReminderStatus $status
 * @property-read Subject $subject
 */
class Reminder extends TenantModel
{
    protected $fillable = ['subject_id', 'due_date', 'type', 'description', 'status'];

    protected function casts(): array
    {
        return [
            'due_date' => 'immutable_date',
            'status' => ReminderStatus::class,
        ];
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
