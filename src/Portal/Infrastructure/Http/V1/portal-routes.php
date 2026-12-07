<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Workshop\Portal\Infrastructure\Http\V1\PortalController;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireIdempotencyKey;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireIfMatch;

/*
 * API del portal del cliente. PortalServiceProvider las monta bajo
 * /api/v1/portal con un link vigente en la sesión (RequirePortalLink). La
 * decisión tiene límite de 10 por hora por link.
 */
Route::controller(PortalController::class)
    ->name('api.v1.portal.')
    ->group(function (): void {
        Route::get('job', 'job')->name('job');
        Route::get('photos/{photo}/file', 'photo')->whereUuid('photo')->name('photos.file');
        Route::post('quote/decisions', 'decide')
            ->middleware(['throttle:portal-decisions', RequireIfMatch::class, RequireIdempotencyKey::class])
            ->name('quote.decisions');
    });
