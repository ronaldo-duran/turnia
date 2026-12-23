<?php

// SPDX-License-Identifier: AGPL-3.0-only

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\HandoffStatus;
use App\Enums\ReminderStatus;
use App\Enums\ServiceRecordType;
use App\Enums\SubjectType;
use App\Support\Database\Tables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('professionals', function (Blueprint $table) {
            Tables::tenantOwned($table);
            Tables::tenantReference($table, 'user_id', 'users', nullable: true);
            $table->string('name');
            $table->string('specialty')->nullable();
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('services', function (Blueprint $table) {
            Tables::tenantOwned($table);
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedSmallInteger('buffer_minutes')->default(0);
            $table->decimal('price', 12, 2);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE services ADD CONSTRAINT services_duration_check CHECK (duration_minutes > 0 AND buffer_minutes >= 0 AND price >= 0)');

        Schema::create('professional_service', function (Blueprint $table) {
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('professional_id');
            $table->foreignId('service_id');
            $table->primary(['professional_id', 'service_id']);
            $table->foreign(['professional_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('professionals')->cascadeOnDelete();
            $table->foreign(['service_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('services')->cascadeOnDelete();
        });

        Schema::create('schedules', function (Blueprint $table) {
            Tables::tenantOwned($table);
            Tables::tenantReference($table, 'professional_id', 'professionals');
            $table->unsignedTinyInteger('weekday')->comment('ISO-8601: 1 = Monday, 7 = Sunday');
            $table->time('start_time');
            $table->time('end_time');
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE schedules ADD CONSTRAINT schedules_range_check CHECK (weekday BETWEEN 1 AND 7 AND end_time > start_time)');

        Schema::create('time_offs', function (Blueprint $table) {
            Tables::tenantOwned($table);
            Tables::tenantReference($table, 'professional_id', 'professionals');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('reason')->nullable();
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE time_offs ADD CONSTRAINT time_offs_range_check CHECK (ends_at > starts_at)');

        Schema::create('contacts', function (Blueprint $table) {
            Tables::tenantOwned($table);
            $table->string('name');
            $table->string('phone', 16);
            $table->string('email')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'phone']);
        });
        DB::statement("ALTER TABLE contacts ADD CONSTRAINT contacts_phone_check CHECK (phone ~ '^\\+[1-9][0-9]{7,14}$')");

        Schema::create('subjects', function (Blueprint $table) {
            Tables::tenantOwned($table);
            Tables::tenantReference($table, 'contact_id', 'contacts');
            $table->string('type', 16);
            $table->string('name');
            $table->date('birthdate')->nullable();
            $table->jsonb('attributes')->default('{}');
            $table->timestampsTz();
        });
        Tables::enumCheck('subjects', 'type', SubjectType::values());

        Schema::create('appointments', function (Blueprint $table) {
            Tables::tenantOwned($table);
            Tables::tenantReference($table, 'contact_id', 'contacts');
            Tables::tenantReference($table, 'subject_id', 'subjects');
            Tables::tenantReference($table, 'professional_id', 'professionals');
            Tables::tenantReference($table, 'service_id', 'services');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('status', 32);
            $table->string('source', 16);
            $table->text('notes')->nullable();
            $table->string('cancelled_reason')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'starts_at']);
        });
        Tables::enumCheck('appointments', 'status', AppointmentStatus::values());
        Tables::enumCheck('appointments', 'source', AppointmentSource::values());
        DB::statement('ALTER TABLE appointments ADD CONSTRAINT appointments_range_check CHECK (ends_at > starts_at)');

        Schema::create('service_records', function (Blueprint $table) {
            Tables::tenantOwned($table);
            Tables::tenantReference($table, 'subject_id', 'subjects');
            Tables::tenantReference($table, 'professional_id', 'professionals');
            Tables::tenantReference($table, 'appointment_id', 'appointments', nullable: true);
            $table->timestampTz('occurred_at');
            $table->string('type', 16);
            $table->text('summary');
            $table->jsonb('data')->default('{}');
            $table->timestampsTz();
        });
        Tables::enumCheck('service_records', 'type', ServiceRecordType::values());

        Schema::create('vaccinations', function (Blueprint $table) {
            Tables::tenantOwned($table);
            Tables::tenantReference($table, 'subject_id', 'subjects');
            Tables::tenantReference($table, 'professional_id', 'professionals', nullable: true);
            $table->string('vaccine_name');
            $table->date('applied_at');
            $table->date('next_due_at')->nullable();
            $table->string('lot')->nullable();
            $table->timestampsTz();
        });

        Schema::create('reminders', function (Blueprint $table) {
            Tables::tenantOwned($table);
            Tables::tenantReference($table, 'subject_id', 'subjects');
            $table->date('due_date');
            $table->string('type', 32);
            $table->string('description');
            $table->string('status', 16)->default('pending');
            $table->timestampsTz();
        });
        Tables::enumCheck('reminders', 'status', ReminderStatus::values());

        Schema::create('knowledge_documents', function (Blueprint $table) {
            Tables::tenantOwned($table);
            $table->string('title');
            $table->text('content');
            $table->timestampsTz();
        });

        Schema::create('handoffs', function (Blueprint $table) {
            Tables::tenantOwned($table);
            // Someone who is not registered yet can also ask for a person.
            Tables::tenantReference($table, 'contact_id', 'contacts', nullable: true);
            $table->string('phone', 16);
            $table->string('external_conversation_id')->nullable();
            $table->string('reason');
            $table->text('summary');
            $table->string('status', 16)->default('open');
            $table->timestampsTz();
        });
        Tables::enumCheck('handoffs', 'status', HandoffStatus::values());

        Schema::create('channel_inboxes', function (Blueprint $table) {
            Tables::tenantOwned($table);
            $table->string('provider', 32);
            $table->string('external_inbox_id');
            $table->timestampsTz();
            $table->unique(['provider', 'external_inbox_id']);
        });
        Tables::enumCheck('channel_inboxes', 'provider', ['chatwoot']);
    }

    public function down(): void
    {
        foreach (['channel_inboxes', 'handoffs', 'knowledge_documents', 'reminders', 'vaccinations', 'service_records',
            'appointments', 'subjects', 'contacts', 'time_offs', 'schedules', 'professional_service', 'services', 'professionals'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
