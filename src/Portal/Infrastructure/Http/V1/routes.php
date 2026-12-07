<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Workshop\Portal\Infrastructure\Http\V1\PortalLinkController;

/*
 * Links del portal, del lado del taller. PortalServiceProvider las monta
 * bajo /api/v1 con sesión de la app obligatoria. Generar un link no lleva
 * Idempotency-Key a propósito: el token no se guarda en ningún lado, ni en
 * la tabla de idempotencia, y repetir solo crea otro link.
 */
Route::controller(PortalLinkController::class)->group(function (): void {
    Route::get('quotes/{quote}/links', 'quoteIndex')->whereUuid('quote')->name('api.v1.quotes.links.index');
    Route::post('quotes/{quote}/links', 'storeForQuote')->whereUuid('quote')->name('api.v1.quotes.links.store');
    Route::get('work-orders/{workOrder}/links', 'orderIndex')->whereUuid('workOrder')->name('api.v1.work-orders.links.index');
    Route::post('work-orders/{workOrder}/links', 'storeForOrder')->whereUuid('workOrder')->name('api.v1.work-orders.links.store');

    Route::get('portal-links/{link}', 'show')->whereUuid('link')->name('api.v1.portal-links.show');
    Route::delete('portal-links/{link}', 'destroy')->whereUuid('link')->name('api.v1.portal-links.destroy');
});
