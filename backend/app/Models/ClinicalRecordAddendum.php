<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $clinical_record_id
 * @property int $author_user_id
 * @property string $content
 * @property-read ClinicalRecord $record
 * @property-read User $author
 */
class ClinicalRecordAddendum extends TenantModel
{
    public const UPDATED_AT = null;

    protected $table = 'clinical_record_addenda';

    protected $fillable = ['clinical_record_id', 'author_user_id', 'content'];

    /** @return BelongsTo<ClinicalRecord, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(ClinicalRecord::class, 'clinical_record_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }
}
