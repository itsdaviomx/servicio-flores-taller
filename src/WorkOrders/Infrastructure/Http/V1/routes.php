<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireIdempotencyKey;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireIfMatch;
use Workshop\WorkOrders\Infrastructure\Http\V1\DashboardController;
use Workshop\WorkOrders\Infrastructure\Http\V1\WorkOrderController;

/*
 * Rutas del módulo WorkOrders. WorkOrdersServiceProvider las monta bajo
 * /api/v1 con sesión obligatoria. Las altas (directa o desde una
 * cotización) exigen Idempotency-Key; los cambios, If-Match.
 */
Route::controller(WorkOrderController::class)->group(function (): void {
    Route::prefix('work-orders')
        ->name('api.v1.work-orders.')
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware(RequireIdempotencyKey::class)->name('store');
            Route::get('{workOrder}', 'show')->whereUuid('workOrder')->name('show');
            Route::get('{workOrder}/status-changes', 'statusChanges')->whereUuid('workOrder')->name('status-changes.index');

            Route::middleware(RequireIfMatch::class)->group(function (): void {
                Route::patch('{workOrder}', 'patch')->whereUuid('workOrder')->name('patch');
                Route::put('{workOrder}/items', 'replaceItems')->whereUuid('workOrder')->name('items');
                Route::post('{workOrder}/status-changes', 'changeStatus')->whereUuid('workOrder')->name('status-changes.store');
            });
        });

    Route::post('quotes/{quote}/work-order', 'convertQuote')
        ->whereUuid('quote')
        ->middleware(RequireIdempotencyKey::class)
        ->name('api.v1.quotes.work-order');
});

Route::get('dashboard', DashboardController::class)->name('api.v1.dashboard');
