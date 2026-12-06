<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Workshop\Collaborators\Application\AssignableOrders;
use Workshop\Collaborators\Application\Queries\AssignmentQueries;
use Workshop\Collaborators\Application\Queries\CollaboratorQueries;
use Workshop\Collaborators\Domain\AssignmentRepository;
use Workshop\Collaborators\Domain\CollaboratorRepository;
use Workshop\Collaborators\Infrastructure\Persistence\EloquentAssignmentQueries;
use Workshop\Collaborators\Infrastructure\Persistence\EloquentAssignmentRepository;
use Workshop\Collaborators\Infrastructure\Persistence\EloquentCollaboratorQueries;
use Workshop\Collaborators\Infrastructure\Persistence\EloquentCollaboratorRepository;

/**
 * Ensambla el módulo: enlaza cada puerto con su adaptador y monta las rutas
 * HTTP. El puerto hacia órdenes usa el repositorio de ese módulo, no sus
 * tablas.
 */
final class CollaboratorsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        CollaboratorRepository::class => EloquentCollaboratorRepository::class,
        AssignmentRepository::class => EloquentAssignmentRepository::class,
        CollaboratorQueries::class => EloquentCollaboratorQueries::class,
        AssignmentQueries::class => EloquentAssignmentQueries::class,
        AssignableOrders::class => ModuleAssignableOrders::class,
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
