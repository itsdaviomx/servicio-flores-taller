<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Workshop\Customers\Application\OpenWorkOrders;
use Workshop\Customers\Application\Queries\CustomerQueries;
use Workshop\Customers\Application\Queries\VehicleQueries;
use Workshop\Customers\Domain\CustomerRepository;
use Workshop\Customers\Domain\VehicleRepository;
use Workshop\Customers\Infrastructure\Persistence\EloquentCustomerQueries;
use Workshop\Customers\Infrastructure\Persistence\EloquentCustomerRepository;
use Workshop\Customers\Infrastructure\Persistence\EloquentVehicleQueries;
use Workshop\Customers\Infrastructure\Persistence\EloquentVehicleRepository;

/**
 * Ensambla el módulo: enlaza cada puerto con su adaptador y monta las
 * rutas HTTP. Es el único lugar que conoce ambos lados del hexágono. El
 * puerto hacia órdenes usa el repositorio de ese módulo, no sus tablas.
 */
final class CustomersServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        CustomerRepository::class => EloquentCustomerRepository::class,
        VehicleRepository::class => EloquentVehicleRepository::class,
        CustomerQueries::class => EloquentCustomerQueries::class,
        VehicleQueries::class => EloquentVehicleQueries::class,
        OpenWorkOrders::class => ModuleOpenWorkOrders::class,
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
