<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Workshop\Catalog\Infrastructure\Http\V1\ServiceController;

/*
 * Rutas del módulo Catalog. CatalogServiceProvider las monta bajo /api/v1
 * con sesión obligatoria. Los servicios no se crean offline: no hay PUT.
 */
Route::controller(ServiceController::class)
    ->prefix('services')
    ->name('api.v1.services.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{service}', 'show')->whereUuid('service')->name('show');
        Route::patch('{service}', 'patch')->whereUuid('service')->name('patch');
        Route::delete('{service}', 'destroy')->whereUuid('service')->name('destroy');
    });
