<?php

// SPDX-License-Identifier: AGPL-3.0-only

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channel_inboxes', function (Blueprint $table) {
            // Ids of the external system, not foreign keys.
            $table->string('external_account_id')->nullable();
            $table->string('external_team_id')->nullable();
        });
        Schema::table('appointments', function (Blueprint $table) {
            $table->timestampTz('reminder_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('channel_inboxes', fn (Blueprint $table) => $table->dropColumn(['external_account_id', 'external_team_id']));
        Schema::table('appointments', fn (Blueprint $table) => $table->dropColumn('reminder_sent_at'));
    }
};
