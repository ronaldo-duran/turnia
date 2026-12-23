<?php

// SPDX-License-Identifier: AGPL-3.0-only

use App\Domain\DomainException;
use App\Http\Middleware\SetTenantFromHeader;
use App\Http\Middleware\SetTenantFromUser;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Tenant middleware must run before route model binding, whose queries are tenant-scoped.
        $middleware->prependToPriorityList(SubstituteBindings::class, SetTenantFromUser::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, SetTenantFromHeader::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->dontReport(DomainException::class);
        // Compact, stable errors: { "error": code, "message": text }.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return match (true) {
                    $e instanceof DomainException && $request->expectsJson() => response()->json(['error' => $e->errorCode, 'message' => $e->getMessage()], $e->status),
                    $e instanceof DomainException => back()->withInput()->with('error', $e->getMessage()),
                    // A row that others reference (RESTRICT foreign keys).
                    $e instanceof QueryException && $request->isMethod('delete') && in_array($e->getCode(), ['23001', '23503'], true) => back()->with('error', 'No se puede eliminar porque tiene información asociada. Puedes desactivarlo.'),
                    default => null,
                };
            }

            return match (true) {
                $e instanceof DomainException => response()->json(['error' => $e->errorCode, 'message' => $e->getMessage()], $e->status),
                $e instanceof ValidationException => response()->json(['error' => 'validation', 'message' => $e->getMessage(), 'fields' => $e->errors()], 422),
                $e instanceof AuthenticationException => response()->json(['error' => 'unauthenticated', 'message' => 'Invalid or missing token.'], 401),
                $e instanceof NotFoundHttpException => response()->json(['error' => 'not_found', 'message' => 'Not found.'], 404),
                default => null,
            };
        });
    })->create();
