<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $provider
 * @property string $external_inbox_id
 * @property string|null $external_account_id
 * @property string|null $external_team_id
 */
class ChannelInbox extends TenantModel
{
    protected $fillable = ['provider', 'external_inbox_id', 'external_account_id', 'external_team_id'];
}
