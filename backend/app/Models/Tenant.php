<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

use App\Enums\Vertical;
use App\Support\TenantSettings;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property Vertical $vertical
 * @property string $timezone
 * @property array<string, mixed> $settings
 */
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected $fillable = ['name', 'slug', 'vertical', 'timezone', 'settings'];

    protected $attributes = ['timezone' => 'America/Bogota', 'settings' => '{}'];

    protected function casts(): array
    {
        return ['vertical' => Vertical::class, 'settings' => 'array'];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function config(): TenantSettings
    {
        return TenantSettings::make($this->vertical, $this->settings);
    }

    /** Clinical records exist only for veterinary tenants that enable them. */
    public function hasClinicalRecords(): bool
    {
        return $this->vertical === Vertical::Veterinary && $this->config()->clinicalRecordsEnabled();
    }
}
