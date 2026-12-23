<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\ClinicalHistoryPdf;
use App\Domain\Clinical\ClinicalRecordService;
use App\Domain\Clinical\SignedRecordIsImmutable;
use App\Enums\ClinicalAccessAction;
use App\Enums\UserRole;
use App\Enums\Vertical;
use App\Models\ClinicalRecord;
use App\Models\ClinicalRecordAccessLog;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClinicalRecordTest extends TestCase
{
    private Tenant $tenant;

    private User $vet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->actingInTenant($this->makeTenant());
        $this->vet = $this->makeUser($this->tenant, UserRole::Vet);
    }

    private function service(): ClinicalRecordService
    {
        return app(ClinicalRecordService::class);
    }

    private function signedRecord(): ClinicalRecord
    {
        return ClinicalRecord::factory()->signed()->create(['author_user_id' => $this->vet->id]);
    }

    public function test_a_vet_drafts_edits_and_signs(): void
    {
        $record = $this->service()->draft($this->vet, Subject::factory()->create(), ['occurred_at' => now(), 'reason_for_visit' => 'Vómito']);
        $this->service()->updateDraft($this->vet, $record, ['diagnosis' => 'Gastritis']);
        $this->service()->sign($this->vet, $record);

        $this->assertTrue($record->fresh()?->isSigned());
        $this->assertSame('Gastritis', $record->fresh()?->diagnosis);
    }

    public function test_a_signed_record_cannot_be_edited_or_deleted_through_the_model(): void
    {
        $record = $this->signedRecord();

        foreach ([fn () => $record->update(['diagnosis' => 'x']), fn () => $record->delete(),
            fn () => $this->service()->updateDraft($this->vet, $record, ['diagnosis' => 'x'])] as $attempt) {
            try {
                $attempt();
                $this->fail('The change was accepted.');
            } catch (SignedRecordIsImmutable) {
                $record->refresh();
            }
        }
        $this->assertSame('DIAGNOSTICO-RESERVADO', $record->diagnosis);
    }

    /** @return iterable<string, array{string}> */
    public static function rawStatements(): iterable
    {
        yield 'update' => ["UPDATE clinical_records SET diagnosis = 'x'"];
        yield 'unsign' => ['UPDATE clinical_records SET signed_at = NULL'];
        yield 'delete' => ['DELETE FROM clinical_records'];
        yield 'truncate' => ['TRUNCATE clinical_records CASCADE'];
        yield 'update addendum' => ["UPDATE clinical_record_addenda SET content = 'x'"];
        yield 'delete addendum' => ['DELETE FROM clinical_record_addenda'];
        yield 'update log' => ["UPDATE clinical_record_access_logs SET actor = 'x'"];
        yield 'delete log' => ['DELETE FROM clinical_record_access_logs'];
    }

    #[DataProvider('rawStatements')]
    public function test_postgres_blocks_changes_that_bypass_the_application(string $sql): void
    {
        $record = $this->signedRecord();
        $this->service()->addAddendum($this->vet, $record, 'Aclaración');
        $this->service()->open($this->vet, $record);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('append-only');
        DB::unprepared($sql);
    }

    public function test_corrections_go_in_addenda_only_after_signing(): void
    {
        $record = $this->signedRecord();
        $this->service()->addAddendum($this->vet, $record, 'El peso era 12,8 kg.');
        $this->assertSame('El peso era 12,8 kg.', $record->addenda()->sole()->content);

        $draft = ClinicalRecord::factory()->create(['author_user_id' => $this->vet->id]);
        $this->expectException(AuthorizationException::class);
        $this->service()->addAddendum($this->vet, $draft, 'x');
    }

    /** @return iterable<string, array{UserRole, bool, bool}> */
    public static function roles(): iterable
    {
        yield 'owner reads' => [UserRole::Owner, true, false];
        yield 'vet reads and writes' => [UserRole::Vet, true, true];
        yield 'staff sees nothing' => [UserRole::Staff, false, false];
        yield 'receptionist sees nothing' => [UserRole::Receptionist, false, false];
    }

    #[DataProvider('roles')]
    public function test_role_access(UserRole $role, bool $reads, bool $writes): void
    {
        $gate = Gate::forUser($this->makeUser($this->tenant, $role));

        $this->assertSame($reads, $gate->allows('view', $this->signedRecord()));
        $this->assertSame($reads, $gate->allows('viewAny', ClinicalRecord::class));
        $this->assertSame($writes, $gate->allows('create', ClinicalRecord::class));
    }

    public function test_reception_cannot_open_a_record_and_leaves_no_misleading_log(): void
    {
        $record = $this->signedRecord();

        try {
            $this->service()->open($this->makeUser($this->tenant, UserRole::Receptionist), $record);
            $this->fail('Reception opened a clinical record.');
        } catch (AuthorizationException) {
            $this->assertSame(0, ClinicalRecordAccessLog::count());
        }
    }

    public function test_only_the_author_signs_a_draft(): void
    {
        $draft = ClinicalRecord::factory()->create(['author_user_id' => $this->vet->id]);

        $this->expectException(AuthorizationException::class);
        $this->service()->sign($this->makeUser($this->tenant, UserRole::Vet), $draft);
    }

    public function test_the_module_is_off_for_other_verticals(): void
    {
        $salon = $this->actingInTenant($this->makeTenant(['vertical' => Vertical::BeautySalon]));

        $this->assertFalse(Gate::forUser($this->makeUser($salon, UserRole::Owner))->allows('viewAny', ClinicalRecord::class));
        $this->assertFalse(Gate::forUser($this->makeUser($salon, UserRole::Vet))->allows('create', ClinicalRecord::class));
    }

    public function test_every_read_and_export_is_logged(): void
    {
        $record = $this->signedRecord();

        $this->service()->history($this->vet, $record->subject);
        $this->service()->open($this->vet, $record);
        app(ClinicalHistoryPdf::class)->export($this->vet, $record->subject);

        $this->assertSame(
            [ClinicalAccessAction::List, ClinicalAccessAction::View, ClinicalAccessAction::Export],
            ClinicalRecordAccessLog::orderBy('id')->get()->pluck('action')->all(),
        );
        $this->assertSame($this->vet->name, ClinicalRecordAccessLog::firstOrFail()->actor);
    }

    public function test_pdf_contains_signed_records_in_range_with_clinic_author_and_date(): void
    {
        CarbonImmutable::setTestNow('2026-06-15 15:00:00');
        $subject = Subject::factory()->create();
        $make = fn (string $reason, string $local, bool $signed = true) => ClinicalRecord::factory()->create([
            'subject_id' => $subject->id, 'author_user_id' => $this->vet->id, 'reason_for_visit' => $reason,
            'occurred_at' => CarbonImmutable::parse($local, 'America/Bogota'), 'signed_at' => $signed ? now() : null,
        ]);
        $make('Dentro del rango', '2026-05-31 21:30');
        $make('Fuera del rango', '2026-06-01 08:00');
        $make('Borrador', '2026-05-20 08:00', signed: false);

        $html = app(ClinicalHistoryPdf::class)->html($this->vet, $subject, CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-05-31'));

        $this->assertStringContainsString('Dentro del rango', $html);
        $this->assertStringNotContainsString('Fuera del rango', $html);
        $this->assertStringNotContainsString('Borrador', $html);
        $this->assertStringContainsString(e($this->tenant->name), $html);
        $this->assertStringContainsString('Firmado por '.e($this->vet->name), $html);
        $this->assertStringContainsString('15/06/2026 10:00', $html);
        $this->assertStringStartsWith('%PDF', app(ClinicalHistoryPdf::class)->export($this->vet, $subject));
    }
}
