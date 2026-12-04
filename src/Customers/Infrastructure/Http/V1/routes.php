<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Workshop\Customers\Infrastructure\Http\V1\CustomerController;
use Workshop\Customers\Infrastructure\Http\V1\VehicleController;

/*
 * Rutas del módulo Customers. CustomersServiceProvider las monta bajo
 * /api/v1 con sesión obligatoria. Un ID que no es UUID responde 404.
 */
Route::controller(CustomerController::class)
    ->prefix('customers')
    ->name('api.v1.customers.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{customer}', 'show')->whereUuid('customer')->name('show');
        Route::put('{customer}', 'put')->whereUuid('customer')->name('put');
        Route::patch('{customer}', 'patch')->whereUuid('customer')->name('patch');
        Route::delete('{customer}', 'destroy')->whereUuid('customer')->name('destroy');
    });

Route::controller(VehicleController::class)
    ->prefix('vehicles')
    ->name('api.v1.vehicles.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{vehicle}', 'show')->whereUuid('vehicle')->name('show');
        Route::put('{vehicle}', 'put')->whereUuid('vehicle')->name('put');
        Route::patch('{vehicle}', 'patch')->whereUuid('vehicle')->name('patch');
        Route::delete('{vehicle}', 'destroy')->whereUuid('vehicle')->name('destroy');
    });
