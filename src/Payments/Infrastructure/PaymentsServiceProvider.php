<?php

declare(strict_types=1);

namespace Workshop\Payments\Infrastructure;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Workshop\Payments\Application\PayableOrders;
use Workshop\Payments\Application\Queries\PaymentQueries;
use Workshop\Payments\Domain\PaymentRepository;
use Workshop\Payments\Infrastructure\Persistence\EloquentPaymentQueries;
use Workshop\Payments\Infrastructure\Persistence\EloquentPaymentRepository;
use Workshop\Shared\Domain\TaxRate;

/**
 * Ensambla el módulo: enlaza cada puerto con su adaptador, lee la tasa de
 * IVA de la configuración y monta las rutas HTTP. El puerto hacia órdenes
 * usa el repositorio de ese módulo, no sus tablas.
 */
final class PaymentsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        PaymentRepository::class => EloquentPaymentRepository::class,
        PaymentQueries::class => EloquentPaymentQueries::class,
        PayableOrders::class => ModulePayableOrders::class,
    ];

    public function register(): void
    {
        $this->app->singleton(TaxRate::class, fn (): TaxRate => TaxRate::fromString(Config::string('workshop.tax_rate')));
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
