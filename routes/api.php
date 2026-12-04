<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\SessionController;
use Illuminate\Support\Facades\Route;

/*
 * API v1. Todas las rutas de este archivo llevan el prefijo /api/v1
 * (bootstrap/app.php). Convenciones en docs/api.md.
 *
 * Los módulos de src/ registran sus propias rutas desde su
 * ServiceProvider (por ejemplo, CustomersServiceProvider).
 */
Route::post('session', [SessionController::class, 'store'])
    ->middleware('throttle:login')
    ->name('api.v1.session.store');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('session', [SessionController::class, 'show'])->name('api.v1.session.show');
    Route::delete('session', [SessionController::class, 'destroy'])->name('api.v1.session.destroy');
});
