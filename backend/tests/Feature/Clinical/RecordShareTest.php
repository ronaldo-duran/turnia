<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\RecordShareService;
use App\Domain\DomainException;
use App\Enums\ClinicalAccessAction;
use App\Enums\ShareAuthorizationStatus;
use App\Enums\ShareChannel;
use App\Enums\UserRole;
use App\Mail\ClinicalHistoryShared;
use App\Models\ClinicalRecordAccessLog;
use App\Models\Contact;
use App\Models\RecordShareAuthorization;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RecordShareTest extends TestCase
{
    private Subject $subject;

    private User $vet;

    protected function setUp(): void
    {
        parent::setUp();
        $tenant = $this->actingInTenant($this->makeTenant());
        $this->subject = Subject::factory()->create();
        $this->vet = $this->makeUser($tenant, UserRole::Vet);
    }

    private function service(): RecordShareService
    {
        return app(RecordShareService::class);
    }

    /** @param array<string, mixed> $overrides */
    private function makeRequest(array $overrides = []): RecordShareAuthorization
    {
        return $this->service()->request($this->subject, $this->subject->contact, [
            'recipient_name' => 'Clínica de prueba', 'recipient_email' => 'clinica@example.com',
            'evidence' => 'Sí, autorizo el envío', ...$overrides,
        ], ShareChannel::Whatsapp);
    }

    public function test_the_clinic_approves_and_sends_the_pdf(): void
    {
        Mail::fake();
        $authorization = $this->makeRequest();
        $this->assertSame(ShareAuthorizationStatus::Requested, $authorization->status);

        $this->service()->approve($this->vet, $authorization);
        $this->service()->sendByEmail($this->vet, $authorization);

        $this->assertSame(ShareAuthorizationStatus::Sent, $authorization->fresh()?->status);
        $this->assertSame($this->vet->id, $authorization->processed_by);
        Mail::assertSent(ClinicalHistoryShared::class, fn (ClinicalHistoryShared $mail) => $mail->hasTo('clinica@example.com')
            && count($mail->attachments()) === 1 && str_contains($mail->render(), $this->subject->name));
        $log = ClinicalRecordAccessLog::sole();
        $this->assertSame(ClinicalAccessAction::Share, $log->action);
        $this->assertSame($authorization->id, $log->record_share_authorization_id);
    }

    public function test_nothing_is_sent_before_approval(): void
    {
        Mail::fake();
        $authorization = $this->makeRequest();

        foreach (['sendByEmail', 'markAsSent', 'download'] as $method) {
            try {
                $this->service()->{$method}($this->vet, $authorization);
                $this->fail($method.' ran without approval.');
            } catch (DomainException $e) {
                $this->assertSame(409, $e->status);
            }
        }
        Mail::assertNothingSent();
    }

    public function test_a_rejected_request_cannot_be_approved(): void
    {
        $authorization = $this->makeRequest();
        $this->service()->reject($this->vet, $authorization, 'Destinatario sin verificar');

        $this->expectException(DomainException::class);
        $this->service()->approve($this->vet, $authorization);
    }

    public function test_only_the_owner_can_authorize(): void
    {
        $this->expectExceptionMessage('Solo el responsable');

        $this->service()->request($this->subject, Contact::factory()->create(), [
            'recipient_name' => 'X', 'recipient_email' => 'x@example.com', 'evidence' => 'Sí',
        ], ShareChannel::Whatsapp);
    }

    public function test_evidence_is_required(): void
    {
        $this->expectException(DomainException::class);
        $this->makeRequest(['evidence' => '  ']);
    }

    public function test_what_was_authorized_cannot_be_changed_in_the_database(): void
    {
        $this->makeRequest();

        $this->expectException(QueryException::class);
        DB::table('record_share_authorizations')->update(['recipient_email' => 'other@example.com']);
    }

    public function test_reception_cannot_process_requests(): void
    {
        $authorization = $this->makeRequest();

        $this->expectException(AuthorizationException::class);
        $this->service()->approve($this->makeUser($this->subject->tenant, UserRole::Receptionist), $authorization);
    }
}
