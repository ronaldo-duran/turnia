<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Domain\Clinical;

use App\Domain\DomainException;
use App\Enums\ShareAuthorizationStatus as Status;
use App\Enums\ShareChannel;
use App\Enums\ShareScope;
use App\Mail\ClinicalHistoryShared;
use App\Models\Contact;
use App\Models\RecordShareAuthorization;
use App\Models\Subject;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;

/**
 * Sharing a clinical history with a third party:
 * requested -> approved_by_clinic -> sent, or requested -> rejected.
 */
final readonly class RecordShareService
{
    public function __construct(private TenantContext $context, private ClinicalHistoryPdf $pdf) {}

    /** @param array{recipient_name: string, recipient_email?: string|null, recipient_phone?: string|null, scope?: string|null, scope_from?: string|null, scope_to?: string|null, evidence: string} $data */
    public function request(Subject $subject, Contact $owner, array $data, ShareChannel $channel): RecordShareAuthorization
    {
        if (! $this->context->require()->hasClinicalRecords()) {
            throw new DomainException('clinical_records_disabled', 'Este negocio no maneja historia clínica.', 404);
        }
        if ($subject->contact_id !== $owner->id) {
            throw new DomainException('not_the_owner', 'Solo el responsable puede autorizar el envío.', 403);
        }
        if (trim($data['evidence']) === '') {
            throw new DomainException('missing_authorization', 'Falta la autorización explícita del responsable.');
        }

        return RecordShareAuthorization::create([
            ...$data,
            'scope' => $data['scope'] ?? ShareScope::Full->value,
            'subject_id' => $subject->id,
            'contact_id' => $owner->id,
            'authorized_at' => now(),
            'channel' => $channel,
            'status' => Status::Requested,
        ]);
    }

    public function approve(User $user, RecordShareAuthorization $authorization): void
    {
        $this->transition($user, $authorization, Status::Requested, Status::ApprovedByClinic);
    }

    public function reject(User $user, RecordShareAuthorization $authorization, string $reason): void
    {
        $this->transition($user, $authorization, Status::Requested, Status::Rejected, ['rejection_reason' => $reason]);
    }

    /** Email the PDF to the authorized recipient and close the request. */
    public function sendByEmail(User $user, RecordShareAuthorization $authorization): void
    {
        $this->ensureStatus($authorization, Status::ApprovedByClinic);
        if ($authorization->recipient_email === null) {
            throw new DomainException('missing_email', 'El destinatario no tiene correo. Descarga el PDF y márcalo como enviado.');
        }
        $pdf = $this->pdf->forAuthorization($user, $authorization);
        Mail::to($authorization->recipient_email)->send(new ClinicalHistoryShared($this->context->require()->name, $authorization, $pdf));
        $this->transition($user, $authorization, Status::ApprovedByClinic, Status::Sent);
    }

    /** The staff delivered the downloaded PDF through another channel. */
    public function markAsSent(User $user, RecordShareAuthorization $authorization): void
    {
        $this->transition($user, $authorization, Status::ApprovedByClinic, Status::Sent);
    }

    public function download(User $user, RecordShareAuthorization $authorization): string
    {
        if (! in_array($authorization->status, [Status::ApprovedByClinic, Status::Sent], true)) {
            throw new DomainException('not_approved', 'Aprueba la solicitud antes de generar el PDF.', 409);
        }

        return $this->pdf->forAuthorization($user, $authorization);
    }

    /** @param array<string, mixed> $extra */
    private function transition(User $user, RecordShareAuthorization $authorization, Status $from, Status $to, array $extra = []): void
    {
        Gate::forUser($user)->authorize('process', $authorization);
        $this->ensureStatus($authorization, $from);
        $authorization->update([...$extra, 'status' => $to, 'processed_by' => $user->id, 'processed_at' => now()]);
    }

    private function ensureStatus(RecordShareAuthorization $authorization, Status $expected): void
    {
        if ($authorization->status !== $expected) {
            throw new DomainException('invalid_status', 'La solicitud está en estado "'.$authorization->status->label().'" y no admite esta acción.', 409);
        }
    }
}
