<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Console\Commands;

use App\Models\ServiceAccount;
use App\Models\Tenant;
use Illuminate\Console\Command;

class IssueAgentToken extends Command
{
    protected $signature = 'agent:token
        {--name=agent : Service account name}
        {--tenant= : Limit the account to this tenant slug}
        {--from-env : Register the value of AGENT_SERVICE_TOKEN instead of generating one}';

    protected $description = 'Create or rotate the token the agent uses to call the API';

    public function handle(): int
    {
        $tenant = $this->option('tenant') ? Tenant::where('slug', $this->option('tenant'))->firstOrFail() : null;
        $account = ServiceAccount::updateOrCreate(['name' => $this->option('name')], ['tenant_id' => $tenant?->id]);
        $account->tokens()->delete();

        if (! $this->option('from-env')) {
            $this->line($account->createToken('agent', [ServiceAccount::ABILITY])->plainTextToken);

            return self::SUCCESS;
        }

        $token = (string) config('services.agent.token');
        if (strlen($token) < 32) {
            $this->error('AGENT_SERVICE_TOKEN must have at least 32 characters.');

            return self::FAILURE;
        }
        // Sanctum also accepts tokens without the "id|" prefix, looked up by hash.
        $account->tokens()->create(['name' => 'agent', 'token' => hash('sha256', $token), 'abilities' => [ServiceAccount::ABILITY]]);
        $this->info('Agent token registered.');

        return self::SUCCESS;
    }
}
