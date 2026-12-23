<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Console\Commands;

use App\Models\ChannelInbox;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantScope;
use Illuminate\Console\Command;

class LinkChannelInbox extends Command
{
    protected $signature = 'channel:link
        {tenant : Tenant slug}
        {inbox : Id of the Chatwoot inbox}
        {--account= : Id of the Chatwoot account}
        {--team= : Id of the Chatwoot team that receives handoffs}';

    protected $description = 'Say which tenant a Chatwoot inbox belongs to';

    public function handle(TenantContext $context): int
    {
        $tenant = Tenant::where('slug', $this->argument('tenant'))->first();
        if ($tenant === null) {
            $this->error("Unknown tenant: {$this->argument('tenant')}");

            return self::FAILURE;
        }
        $key = ['provider' => 'chatwoot', 'external_inbox_id' => $this->argument('inbox')];
        $taken = ChannelInbox::withoutGlobalScope(TenantScope::class)->where($key)->where('tenant_id', '!=', $tenant->id)->exists();
        if ($taken) {
            $this->error("Inbox {$this->argument('inbox')} already belongs to another tenant.");

            return self::FAILURE;
        }
        $context->run($tenant, fn () => ChannelInbox::updateOrCreate($key, [
            'external_account_id' => $this->option('account'),
            'external_team_id' => $this->option('team'),
        ]));
        $this->info("Inbox {$this->argument('inbox')} linked to {$tenant->slug}.");

        return self::SUCCESS;
    }
}
