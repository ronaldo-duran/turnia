<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Domain\Clinical;

use App\Enums\ClinicalAccessAction;
use App\Models\ClinicalRecord;
use App\Models\ClinicalRecordAddendum;
use App\Models\Subject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/** The only entry point to clinical content. It authorizes and logs every access. */
final readonly class ClinicalRecordService
{
    public function __construct(private ClinicalAccessLogger $logger) {}

    /** @param array<string, mixed> $data */
    public function draft(User $vet, Subject $subject, array $data): ClinicalRecord
    {
        Gate::forUser($vet)->authorize('create', ClinicalRecord::class);

        return ClinicalRecord::create([...$data, 'subject_id' => $subject->id, 'author_user_id' => $vet->id, 'signed_at' => null]);
    }

    /** @param array<string, mixed> $data */
    public function updateDraft(User $vet, ClinicalRecord $record, array $data): ClinicalRecord
    {
        if ($record->isSigned()) {
            throw new SignedRecordIsImmutable;
        }
        Gate::forUser($vet)->authorize('update', $record);
        unset($data['subject_id'], $data['author_user_id'], $data['signed_at']);
        $record->update($data);

        return $record;
    }

    public function sign(User $vet, ClinicalRecord $record): ClinicalRecord
    {
        if ($record->isSigned()) {
            throw new SignedRecordIsImmutable;
        }
        Gate::forUser($vet)->authorize('sign', $record);
        $record->update(['signed_at' => now()]);

        return $record;
    }

    public function addAddendum(User $vet, ClinicalRecord $record, string $content): ClinicalRecordAddendum
    {
        Gate::forUser($vet)->authorize('addAddendum', $record);

        return ClinicalRecordAddendum::create([
            'clinical_record_id' => $record->id,
            'author_user_id' => $vet->id,
            'content' => $content,
        ]);
    }

    /** @return Collection<int, ClinicalRecord> */
    public function history(User $reader, Subject $subject): Collection
    {
        Gate::forUser($reader)->authorize('viewAny', ClinicalRecord::class);
        $this->logger->log(ClinicalAccessAction::List, $subject, $reader);

        return ClinicalRecord::with('author')->whereBelongsTo($subject)->orderByDesc('occurred_at')->get();
    }

    public function open(User $reader, ClinicalRecord $record): ClinicalRecord
    {
        Gate::forUser($reader)->authorize('view', $record);
        $record->loadMissing(['subject.contact', 'author', 'addenda.author']);
        $this->logger->log(ClinicalAccessAction::View, $record->subject, $reader, $record);

        return $record;
    }

    /**
     * Date of the last signed visit: administrative data, the only thing the agent may know.
     */
    public function lastVisitAt(Subject $subject): ?CarbonImmutable
    {
        return ClinicalRecord::whereBelongsTo($subject)->whereNotNull('signed_at')
            ->latest('occurred_at')->first(['id', 'tenant_id', 'occurred_at'])?->occurred_at;
    }
}
