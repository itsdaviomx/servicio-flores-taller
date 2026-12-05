<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Workshop\Quotes\Infrastructure\Http\V1\QuoteController;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireIdempotencyKey;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireIfMatch;

/*
 * Rutas del módulo Quotes. QuotesServiceProvider las monta bajo /api/v1 con
 * sesión obligatoria. Cambios, bajas y decisiones exigen If-Match
 * (concurrencia optimista); las decisiones, además, Idempotency-Key.
 */
Route::controller(QuoteController::class)
    ->prefix('quotes')
    ->name('api.v1.quotes.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{quote}', 'show')->whereUuid('quote')->name('show');
        Route::put('{quote}', 'put')->whereUuid('quote')->name('put');

        Route::middleware(RequireIfMatch::class)->group(function (): void {
            Route::patch('{quote}', 'patch')->whereUuid('quote')->name('patch');
            Route::put('{quote}/items', 'replaceItems')->whereUuid('quote')->name('items');
            Route::delete('{quote}', 'destroy')->whereUuid('quote')->name('destroy');

            Route::post('{quote}/decisions', 'decide')
                ->whereUuid('quote')
                ->middleware(RequireIdempotencyKey::class)
                ->name('decisions');
        });
    });
