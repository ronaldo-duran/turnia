<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Domain\Clinical;

use App\Enums\ClinicalAccessAction;
use App\Enums\ShareScope;
use App\Models\ClinicalRecord;
use App\Models\RecordShareAuthorization;
use App\Models\Subject;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Gate;

/** Exports signed records to PDF. Drafts are never exported. */
final readonly class ClinicalHistoryPdf
{
    public function __construct(private TenantContext $context, private ClinicalAccessLogger $logger) {}

    public function export(User $user, Subject $subject, ?CarbonInterface $from = null, ?CarbonInterface $to = null): string
    {
        Gate::forUser($user)->authorize('viewAny', ClinicalRecord::class);
        $this->logger->log(ClinicalAccessAction::Export, $subject, $user);

        return $this->render($user, $subject, $from, $to);
    }

    /** Only what the owner authorized: the full history or the date range. */
    public function forAuthorization(User $user, RecordShareAuthorization $authorization): string
    {
        Gate::forUser($user)->authorize('process', $authorization);
        $this->logger->log(ClinicalAccessAction::Share, $authorization->subject, $user, authorization: $authorization);
        $isRange = $authorization->scope === ShareScope::Range;

        return $this->render($user, $authorization->subject, $isRange ? $authorization->scope_from : null, $isRange ? $authorization->scope_to : null);
    }

    public function html(User $user, Subject $subject, ?CarbonInterface $from, ?CarbonInterface $to): string
    {
        $tenant = $this->context->require();
        $records = ClinicalRecord::with(['author', 'addenda.author'])
            ->whereBelongsTo($subject)
            ->whereNotNull('signed_at')
            ->when($from !== null, fn ($q) => $q->where('occurred_at', '>=', $this->localMidnight($from, $tenant->timezone)))
            ->when($to !== null, fn ($q) => $q->where('occurred_at', '<', $this->localMidnight($to, $tenant->timezone)->addDay()))
            ->orderBy('occurred_at')
            ->get();

        return view('pdf.clinical-history', [
            'tenant' => $tenant, 'subject' => $subject->loadMissing('contact'), 'records' => $records,
            'from' => $from, 'to' => $to, 'generatedAt' => now($tenant->timezone), 'generatedBy' => $user,
        ])->render();
    }

    private function render(User $user, Subject $subject, ?CarbonInterface $from, ?CarbonInterface $to): string
    {
        return Pdf::loadHTML($this->html($user, $subject, $from, $to))->setPaper('letter')->output();
    }

    private function localMidnight(?CarbonInterface $date, string $timezone): CarbonImmutable
    {
        return CarbonImmutable::parse($date?->toDateString(), $timezone)->utc();
    }
}
