<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Workshop\Payments\Infrastructure\Http\V1\PaymentController;
use Workshop\Payments\Infrastructure\Http\V1\PaymentReportController;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireIdempotencyKey;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireIfMatch;

/*
 * Rutas del módulo Payments. PaymentsServiceProvider las monta bajo /api/v1
 * con sesión obligatoria. El alta exige Idempotency-Key (tiene efecto
 * económico); los cambios y la cancelación, If-Match.
 */
Route::controller(PaymentController::class)->group(function (): void {
    Route::get('work-orders/{workOrder}/payments', 'index')->whereUuid('workOrder')->name('api.v1.work-orders.payments.index');
    Route::post('work-orders/{workOrder}/payments', 'store')
        ->whereUuid('workOrder')
        ->middleware(RequireIdempotencyKey::TRANSACTIONAL)
        ->name('api.v1.work-orders.payments.store');

    Route::prefix('payments')
        ->name('api.v1.payments.')
        ->group(function (): void {
            Route::get('{payment}', 'show')->whereUuid('payment')->name('show');

            Route::middleware(RequireIfMatch::class)->group(function (): void {
                Route::patch('{payment}', 'patch')->whereUuid('payment')->name('patch');
                Route::post('{payment}/cancellation', 'cancel')->whereUuid('payment')->name('cancellation');
            });
        });
});

Route::get('reports/payments', PaymentReportController::class)->name('api.v1.reports.payments');
