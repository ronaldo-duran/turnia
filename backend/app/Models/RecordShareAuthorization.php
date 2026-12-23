<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

use App\Enums\ShareAuthorizationStatus;
use App\Enums\ShareChannel;
use App\Enums\ShareScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $subject_id
 * @property int $contact_id
 * @property string $recipient_name
 * @property string|null $recipient_email
 * @property string|null $recipient_phone
 * @property ShareScope $scope
 * @property CarbonImmutable|null $scope_from
 * @property CarbonImmutable|null $scope_to
 * @property CarbonImmutable $authorized_at
 * @property ShareChannel $channel
 * @property string $evidence
 * @property ShareAuthorizationStatus $status
 * @property int|null $processed_by
 * @property CarbonImmutable|null $processed_at
 * @property string|null $rejection_reason
 * @property-read Subject $subject
 * @property-read Contact $contact
 * @property-read User|null $processor
 */
class RecordShareAuthorization extends TenantModel
{
    protected $fillable = ['subject_id', 'contact_id', 'recipient_name', 'recipient_email', 'recipient_phone', 'scope', 'scope_from', 'scope_to', 'authorized_at', 'channel', 'evidence', 'status', 'processed_by', 'processed_at', 'rejection_reason'];

    protected function casts(): array
    {
        return [
            'scope' => ShareScope::class,
            'scope_from' => 'immutable_date',
            'scope_to' => 'immutable_date',
            'authorized_at' => 'immutable_datetime',
            'channel' => ShareChannel::class,
            'status' => ShareAuthorizationStatus::class,
            'processed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<User, $this> */
    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
