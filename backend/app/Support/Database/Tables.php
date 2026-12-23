<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Support\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/** Migration helpers. */
final class Tables
{
    /**
     * Tenant-owned table: tenant_id plus UNIQUE (id, tenant_id), the target of tenantReference().
     */
    public static function tenantOwned(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
        $table->unique(['id', 'tenant_id']);
    }

    /**
     * Composite foreign key, so PostgreSQL itself rejects a reference to another tenant's row.
     */
    public static function tenantReference(Blueprint $table, string $column, string $on, bool $nullable = false): void
    {
        $table->foreignId($column)->nullable($nullable)->index();
        $table->foreign([$column, 'tenant_id'])->references(['id', 'tenant_id'])->on($on)->restrictOnDelete();
    }

    /** @param list<string> $values */
    public static function enumCheck(string $table, string $column, array $values): void
    {
        $list = implode(', ', array_map(fn (string $v) => "'".$v."'", $values));
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$column}_check CHECK ({$column} IN ({$list}))");
    }
}
