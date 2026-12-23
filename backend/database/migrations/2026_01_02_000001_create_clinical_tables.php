<?php

// SPDX-License-Identifier: AGPL-3.0-only

use App\Enums\ClinicalAccessAction;
use App\Enums\ShareAuthorizationStatus;
use App\Enums\ShareChannel;
use App\Enums\ShareScope;
use App\Support\Database\Tables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical_records', function (Blueprint $table) {
            Tables::tenantOwned($table);
            Tables::tenantReference($table, 'subject_id', 'subjects');
            Tables::tenantReference($table, 'appointment_id', 'appointments', nullable: true);
            Tables::tenantReference($table, 'author_user_id', 'users');
            $table->timestampTz('occurred_at');
            $table->text('reason_for_visit');
            $table->text('anamnesis')->nullable();
            $table->jsonb('physical_exam')->default('{}');
            $table->text('diagnosis')->nullable();
            $table->text('treatment_plan')->nullable();
            $table->jsonb('prescriptions')->default('[]');
            $table->text('observations')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('clinical_record_addenda', function (Blueprint $table) {
            Tables::tenantOwned($table);
            Tables::tenantReference($table, 'clinical_record_id', 'clinical_records');
            Tables::tenantReference($table, 'author_user_id', 'users');
            $table->text('content');
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('record_share_authorizations', function (Blueprint $table) {
            Tables::tenantOwned($table);
            Tables::tenantReference($table, 'subject_id', 'subjects');
            Tables::tenantReference($table, 'contact_id', 'contacts');
            $table->string('recipient_name');
            $table->string('recipient_email')->nullable();
            $table->string('recipient_phone', 16)->nullable();
            $table->string('scope', 16);
            $table->date('scope_from')->nullable();
            $table->date('scope_to')->nullable();
            $table->timestampTz('authorized_at');
            $table->string('channel', 16);
            $table->text('evidence')->comment('Literal text with which the owner gave the authorization');
            $table->string('status', 32);
            Tables::tenantReference($table, 'processed_by', 'users', nullable: true);
            $table->timestampTz('processed_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->timestampsTz();
        });
        Tables::enumCheck('record_share_authorizations', 'scope', ShareScope::values());
        Tables::enumCheck('record_share_authorizations', 'channel', ShareChannel::values());
        Tables::enumCheck('record_share_authorizations', 'status', ShareAuthorizationStatus::values());
        DB::statement('ALTER TABLE record_share_authorizations ADD CONSTRAINT record_share_recipient_check CHECK (recipient_email IS NOT NULL OR recipient_phone IS NOT NULL)');
        DB::statement("ALTER TABLE record_share_authorizations ADD CONSTRAINT record_share_evidence_check CHECK (btrim(evidence) <> '')");

        Schema::create('clinical_record_access_logs', function (Blueprint $table) {
            Tables::tenantOwned($table);
            Tables::tenantReference($table, 'subject_id', 'subjects');
            Tables::tenantReference($table, 'clinical_record_id', 'clinical_records', nullable: true);
            Tables::tenantReference($table, 'record_share_authorization_id', 'record_share_authorizations', nullable: true);
            Tables::tenantReference($table, 'user_id', 'users', nullable: true);
            $table->string('actor')->comment('Name at the time of access; also identifies non-human callers');
            $table->string('action', 16);
            $table->string('ip', 45)->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });
        Tables::enumCheck('clinical_record_access_logs', 'action', ClinicalAccessAction::values());

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION forbid_signed_clinical_record_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.signed_at IS NOT NULL THEN
                    RAISE EXCEPTION 'signed clinical records are append-only' USING ERRCODE = 'restrict_violation';
                END IF;
                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END $$;

            CREATE OR REPLACE FUNCTION forbid_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION '% is append-only', TG_TABLE_NAME USING ERRCODE = 'restrict_violation';
            END $$;

            CREATE OR REPLACE FUNCTION forbid_share_evidence_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF (NEW.evidence, NEW.authorized_at, NEW.subject_id, NEW.contact_id, NEW.recipient_name, NEW.recipient_email,
                    NEW.recipient_phone, NEW.scope, NEW.scope_from, NEW.scope_to)
                   IS DISTINCT FROM
                   (OLD.evidence, OLD.authorized_at, OLD.subject_id, OLD.contact_id, OLD.recipient_name, OLD.recipient_email,
                    OLD.recipient_phone, OLD.scope, OLD.scope_from, OLD.scope_to) THEN
                    RAISE EXCEPTION 'what the owner authorized cannot be changed' USING ERRCODE = 'restrict_violation';
                END IF;
                RETURN NEW;
            END $$;

            CREATE TRIGGER clinical_records_append_only BEFORE UPDATE OR DELETE ON clinical_records
                FOR EACH ROW EXECUTE FUNCTION forbid_signed_clinical_record_change();
            CREATE TRIGGER clinical_records_no_truncate BEFORE TRUNCATE ON clinical_records
                FOR EACH STATEMENT EXECUTE FUNCTION forbid_change();

            CREATE TRIGGER clinical_record_addenda_append_only BEFORE UPDATE OR DELETE ON clinical_record_addenda
                FOR EACH ROW EXECUTE FUNCTION forbid_change();
            CREATE TRIGGER clinical_record_addenda_no_truncate BEFORE TRUNCATE ON clinical_record_addenda
                FOR EACH STATEMENT EXECUTE FUNCTION forbid_change();

            CREATE TRIGGER clinical_record_access_logs_append_only BEFORE UPDATE OR DELETE ON clinical_record_access_logs
                FOR EACH ROW EXECUTE FUNCTION forbid_change();
            CREATE TRIGGER clinical_record_access_logs_no_truncate BEFORE TRUNCATE ON clinical_record_access_logs
                FOR EACH STATEMENT EXECUTE FUNCTION forbid_change();

            CREATE TRIGGER record_share_evidence BEFORE UPDATE ON record_share_authorizations
                FOR EACH ROW EXECUTE FUNCTION forbid_share_evidence_change();
            CREATE TRIGGER record_share_no_delete BEFORE DELETE ON record_share_authorizations
                FOR EACH ROW EXECUTE FUNCTION forbid_change();
            SQL);
    }

    public function down(): void
    {
        foreach (['clinical_record_access_logs', 'record_share_authorizations', 'clinical_record_addenda', 'clinical_records'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS forbid_signed_clinical_record_change(), forbid_change(), forbid_share_evidence_change()');
    }
};
