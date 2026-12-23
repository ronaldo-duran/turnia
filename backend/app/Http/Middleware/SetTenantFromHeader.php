<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Middleware;

use App\Models\ServiceAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Agent API: X-Tenant says who the call is for, and the token says whether that is allowed. */
final readonly class SetTenantFromHeader
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|ServiceAccount|null $account Sanctum tokens belong to service accounts */
        $account = $request->user();
        abort_unless($account instanceof ServiceAccount && $account->tokenCan(ServiceAccount::ABILITY), 403);
        abort_if($request->header('X-Tenant') === null, 400, 'Missing X-Tenant header.');

        $tenant = Tenant::where('slug', $request->header('X-Tenant'))->first();
        // Same answer for "does not exist" and "not yours".
        abort_if($tenant === null || ! $account->canActFor($tenant), 403, 'Unknown tenant for this token.');
        $this->context->set($tenant);

        return $next($request);
    }
}
