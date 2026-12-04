<?php

declare(strict_types=1);

namespace Workshop\Catalog\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Workshop\Catalog\Application\Queries\ServiceQueries;
use Workshop\Catalog\Domain\ServiceRepository;
use Workshop\Catalog\Infrastructure\Persistence\EloquentServiceQueries;
use Workshop\Catalog\Infrastructure\Persistence\EloquentServiceRepository;

/** Ensambla el módulo: puertos → adaptadores y rutas HTTP. */
final class CatalogServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        ServiceRepository::class => EloquentServiceRepository::class,
        ServiceQueries::class => EloquentServiceQueries::class,
    ];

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
