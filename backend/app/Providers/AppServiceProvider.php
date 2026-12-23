<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Providers;

use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped, not singleton: long-lived workers must not leak a tenant between jobs.
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        Model::shouldBeStrict(! $this->app->isProduction());

        JsonResource::withoutWrapping();
        Paginator::useBootstrapFive();
        View::composer(['components.layouts.panel', 'panel.*'], function (ViewContract $view): void {
            $tenant = app(TenantContext::class)->get();
            $view->with(['tenant' => $tenant, 'tenantConfig' => $tenant?->config()]);
        });
        Blade::directive('local', fn (string $e) => "<?php echo e(\\App\\Support\\LocalTime::local({$e})->format('d/m/Y H:i')); ?>");

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(30)->by((string) $request->ip()),
        ]);
        RateLimiter::for('agent', fn (Request $request) => Limit::perMinute(1200)->by((string) $request->user()?->getAuthIdentifier()));

        // Dev dependency: docs/api/openapi.json is exported with `php artisan scramble:export`.
        if (class_exists(Scramble::class)) {
            Scramble::configure()->withDocumentTransformers(function (OpenApi $openApi): void {
                $openApi->secure(SecurityScheme::http('bearer'));
            })->withOperationTransformers(function (Operation $operation): void {
                $operation->addParameters([Parameter::make('X-Tenant', 'header')->setSchema(Schema::fromType(new StringType))->required(true)]);
            });
        }
    }
}
