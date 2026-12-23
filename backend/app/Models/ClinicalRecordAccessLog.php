<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

use App\Enums\ClinicalAccessAction;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $subject_id
 * @property int|null $clinical_record_id
 * @property int|null $record_share_authorization_id
 * @property int|null $user_id
 * @property string $actor
 * @property ClinicalAccessAction $action
 * @property string|null $ip
 * @property-read Subject $subject
 * @property-read User|null $user
 */
class ClinicalRecordAccessLog extends TenantModel
{
    public const UPDATED_AT = null;

    protected $fillable = ['subject_id', 'clinical_record_id', 'record_share_authorization_id', 'user_id', 'actor', 'action', 'ip'];

    protected function casts(): array
    {
        return [
            'action' => ClinicalAccessAction::class,
        ];
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
