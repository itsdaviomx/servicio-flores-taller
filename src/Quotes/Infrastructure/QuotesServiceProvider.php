<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Workshop\Quotes\Application\CatalogServices;
use Workshop\Quotes\Application\Queries\QuoteQueries;
use Workshop\Quotes\Application\QuoteNumbers;
use Workshop\Quotes\Application\VehicleOwners;
use Workshop\Quotes\Domain\QuoteRepository;
use Workshop\Quotes\Infrastructure\Persistence\DatabaseQuoteNumbers;
use Workshop\Quotes\Infrastructure\Persistence\EloquentQuoteQueries;
use Workshop\Quotes\Infrastructure\Persistence\EloquentQuoteRepository;

/**
 * Ensambla el módulo: enlaza cada puerto con su adaptador y monta las
 * rutas HTTP. Los puertos hacia clientes y catálogo usan los repositorios
 * de esos módulos, no sus tablas.
 */
final class QuotesServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        QuoteRepository::class => EloquentQuoteRepository::class,
        QuoteQueries::class => EloquentQuoteQueries::class,
        QuoteNumbers::class => DatabaseQuoteNumbers::class,
        VehicleOwners::class => ModuleVehicleOwners::class,
        CatalogServices::class => ModuleCatalogServices::class,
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
