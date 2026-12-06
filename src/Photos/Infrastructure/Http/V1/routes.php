<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Workshop\Photos\Infrastructure\Http\V1\PhotoController;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireIdempotencyKey;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireJsonBody;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireMultipartBody;

/*
 * Rutas del módulo Photos. PhotosServiceProvider las monta bajo /api/v1 con
 * sesión obligatoria. Las subidas son `multipart/form-data` (no JSON) y
 * exigen Idempotency-Key: una mala señal no sube dos veces la misma foto.
 */
Route::controller(PhotoController::class)->group(function (): void {
    $upload = fn (string $uri, string $action, string $name) => Route::post($uri, $action)
        ->withoutMiddleware(RequireJsonBody::class)
        ->middleware([RequireMultipartBody::class, RequireIdempotencyKey::class])
        ->name($name);

    Route::get('work-orders/{workOrder}/photos', 'orderIndex')->whereUuid('workOrder')->name('api.v1.work-orders.photos.index');
    $upload('work-orders/{workOrder}/photos', 'storeForOrder', 'api.v1.work-orders.photos.store')->whereUuid('workOrder');

    Route::get('quotes/{quote}/photos', 'quoteIndex')->whereUuid('quote')->name('api.v1.quotes.photos.index');
    $upload('quotes/{quote}/photos', 'storeForQuote', 'api.v1.quotes.photos.store')->whereUuid('quote');

    Route::prefix('photos')
        ->name('api.v1.photos.')
        ->group(function (): void {
            Route::get('{photo}', 'show')->whereUuid('photo')->name('show');
            Route::get('{photo}/file', 'file')->whereUuid('photo')->name('file');
            Route::patch('{photo}', 'patch')->whereUuid('photo')->name('patch');
            Route::delete('{photo}', 'destroy')->whereUuid('photo')->name('destroy');
        });
});
