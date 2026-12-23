<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\ChannelInbox;
use App\Models\ServiceAccount;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ChannelInboxController extends Controller
{
    /**
     * Tenant of an inbox
     *
     * The only call without `X-Tenant`: a message arrives with an inbox, and this says whose it is.
     */
    public function resolve(Request $request, string $provider, string $inbox): JsonResponse
    {
        /** @var User|ServiceAccount|null $account Sanctum tokens belong to service accounts */
        $account = $request->user();
        abort_unless($account instanceof ServiceAccount && $account->tokenCan(ServiceAccount::ABILITY), 403);

        $channel = ChannelInbox::withoutGlobalScope(TenantScope::class)->with('tenant')
            ->where('provider', $provider)->where('external_inbox_id', $inbox)->first();
        abort_if($channel === null || ! $account->canActFor($channel->tenant), 404);

        return response()->json(['tenant' => $channel->tenant->slug, ...$this->present($channel)]);
    }

    /** Inboxes of the tenant */
    public function index(TenantContext $context): JsonResponse
    {
        $context->require();

        return response()->json(ChannelInbox::orderByDesc('id')->get()->map($this->present(...)));
    }

    /** @return array{provider: string, inbox_id: string, account_id: string|null, team_id: string|null} */
    private function present(ChannelInbox $channel): array
    {
        return [
            'provider' => $channel->provider,
            'inbox_id' => $channel->external_inbox_id,
            'account_id' => $channel->external_account_id,
            'team_id' => $channel->external_team_id,
        ];
    }
}
