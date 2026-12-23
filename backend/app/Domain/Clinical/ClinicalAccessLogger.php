<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Domain\Clinical;

use App\Enums\ClinicalAccessAction;
use App\Models\ClinicalRecord;
use App\Models\ClinicalRecordAccessLog;
use App\Models\RecordShareAuthorization;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Http\Request;

/** Records who saw or exported clinical content. Called by every read path, before the content is returned. */
final readonly class ClinicalAccessLogger
{
    public function __construct(private Request $request) {}

    public function log(
        ClinicalAccessAction $action,
        Subject $subject,
        User $user,
        ?ClinicalRecord $record = null,
        ?RecordShareAuthorization $authorization = null,
    ): void {
        ClinicalRecordAccessLog::create([
            'subject_id' => $subject->id,
            'clinical_record_id' => $record?->id,
            'record_share_authorization_id' => $authorization?->id,
            'user_id' => $user->id,
            'actor' => $user->name,
            'action' => $action,
            'ip' => $this->request->ip(),
        ]);
    }
}
