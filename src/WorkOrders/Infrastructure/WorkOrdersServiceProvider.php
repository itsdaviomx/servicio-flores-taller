<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Workshop\WorkOrders\Application\CatalogServices;
use Workshop\WorkOrders\Application\ConvertibleQuotes;
use Workshop\WorkOrders\Application\Queries\DashboardQueries;
use Workshop\WorkOrders\Application\Queries\WorkOrderQueries;
use Workshop\WorkOrders\Application\VehicleOwners;
use Workshop\WorkOrders\Application\VehicleWhereabouts;
use Workshop\WorkOrders\Application\WorkOrderNumbers;
use Workshop\WorkOrders\Domain\WorkOrderRepository;
use Workshop\WorkOrders\Infrastructure\Persistence\DatabaseVehicleWhereabouts;
use Workshop\WorkOrders\Infrastructure\Persistence\DatabaseWorkOrderNumbers;
use Workshop\WorkOrders\Infrastructure\Persistence\EloquentDashboardQueries;
use Workshop\WorkOrders\Infrastructure\Persistence\EloquentWorkOrderQueries;
use Workshop\WorkOrders\Infrastructure\Persistence\EloquentWorkOrderRepository;

/**
 * Ensambla el módulo: enlaza cada puerto con su adaptador y monta las
 * rutas HTTP. Los puertos hacia clientes, catálogo y cotizaciones usan los
 * repositorios de esos módulos, no sus tablas.
 */
final class WorkOrdersServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        WorkOrderRepository::class => EloquentWorkOrderRepository::class,
        WorkOrderQueries::class => EloquentWorkOrderQueries::class,
        DashboardQueries::class => EloquentDashboardQueries::class,
        WorkOrderNumbers::class => DatabaseWorkOrderNumbers::class,
        VehicleOwners::class => ModuleVehicleOwners::class,
        CatalogServices::class => ModuleCatalogServices::class,
        ConvertibleQuotes::class => ModuleConvertibleQuotes::class,
        VehicleWhereabouts::class => DatabaseVehicleWhereabouts::class,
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
