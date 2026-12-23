<?php

// SPDX-License-Identifier: AGPL-3.0-only

use App\Enums\UserRole;
use App\Enums\Vertical;
use App\Support\Database\Tables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('vertical', 32);
            $table->string('timezone', 64)->default('America/Bogota');
            $table->jsonb('settings')->default('{}');
            $table->timestampsTz();
        });
        Tables::enumCheck('tenants', 'vertical', Vertical::values());

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role', 32);
            $table->boolean('active')->default(true);
            $table->rememberToken();
            $table->timestampsTz();
            $table->unique(['id', 'tenant_id']);
        });
        Tables::enumCheck('users', 'role', UserRole::values());
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_tenant_check CHECK ((role = 'superadmin') = (tenant_id IS NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('tenants');
    }
};
