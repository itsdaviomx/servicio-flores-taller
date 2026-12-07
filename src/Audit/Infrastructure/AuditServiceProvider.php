<?php

declare(strict_types=1);

namespace Workshop\Audit\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Workshop\Audit\Application\Queries\AuditLogQueries;
use Workshop\Audit\Infrastructure\Persistence\DatabaseAuditTrail;
use Workshop\Audit\Infrastructure\Persistence\EloquentAuditLogQueries;
use Workshop\Shared\Application\AuditTrail;

/**
 * Ensambla la bitácora: el puerto que usan los casos de uso de todos los
 * módulos para dejar constancia, y su consulta.
 */
final class AuditServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        AuditTrail::class => DatabaseAuditTrail::class,
        AuditLogQueries::class => EloquentAuditLogQueries::class,
    ];

    public function register(): void
    {
        $this->app->when(EloquentAuditLogQueries::class)->needs('$timezone')->giveConfig('workshop.timezone');
    }

    public function boot(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware(['api', 'auth:sanctum'])
            ->prefix('api/v1')
            ->group(__DIR__.'/Http/V1/routes.php');
    }
}
