<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

use App\Enums\HandoffStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int|null $contact_id
 * @property string $phone
 * @property string|null $external_conversation_id
 * @property string $reason
 * @property string $summary
 * @property HandoffStatus $status
 * @property-read Contact|null $contact
 */
class Handoff extends TenantModel
{
    protected $fillable = ['contact_id', 'phone', 'external_conversation_id', 'reason', 'summary', 'status'];

    protected function casts(): array
    {
        return [
            'status' => HandoffStatus::class,
        ];
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
