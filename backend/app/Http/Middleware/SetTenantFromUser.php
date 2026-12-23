<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Panel requests: the tenant is always the one of the signed-in user, never a request parameter. */
final readonly class SetTenantFromUser
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_if($user === null || ! $user->active || $user->tenant === null, 403);

        $this->context->set($user->tenant);

        return $next($request);
    }
}
