<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Workshop\Collaborators\Infrastructure\Http\V1\AssignmentController;
use Workshop\Collaborators\Infrastructure\Http\V1\CollaboratorController;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireIdempotencyKey;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireIfMatch;

/*
 * Rutas del módulo Collaborators. CollaboratorsServiceProvider las monta
 * bajo /api/v1 con sesión obligatoria. Los colaboradores no se crean
 * offline (sin PUT). Mandar un trabajo exige Idempotency-Key; corregirlo,
 * terminarlo o cancelarlo, If-Match.
 */
Route::controller(CollaboratorController::class)
    ->prefix('collaborators')
    ->name('api.v1.collaborators.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{collaborator}', 'show')->whereUuid('collaborator')->name('show');
        Route::patch('{collaborator}', 'patch')->whereUuid('collaborator')->name('patch');
        Route::delete('{collaborator}', 'destroy')->whereUuid('collaborator')->name('destroy');
    });

Route::controller(AssignmentController::class)->group(function (): void {
    Route::get('work-orders/{workOrder}/assignments', 'forOrder')->whereUuid('workOrder')->name('api.v1.work-orders.assignments.index');
    Route::post('work-orders/{workOrder}/assignments', 'store')
        ->whereUuid('workOrder')
        ->middleware(RequireIdempotencyKey::class)
        ->name('api.v1.work-orders.assignments.store');

    Route::prefix('assignments')
        ->name('api.v1.assignments.')
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('{assignment}', 'show')->whereUuid('assignment')->name('show');

            Route::middleware(RequireIfMatch::class)->group(function (): void {
                Route::patch('{assignment}', 'patch')->whereUuid('assignment')->name('patch');
                Route::post('{assignment}/completion', 'finish')->whereUuid('assignment')->name('completion');
                Route::post('{assignment}/cancellation', 'cancel')->whereUuid('assignment')->name('cancellation');
            });
        });
});
