<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Workshop\Audit\Infrastructure\Http\V1\AuditLogController;

/*
 * Bitácora, de solo lectura. AuditServiceProvider la monta bajo /api/v1
 * con sesión de la app obligatoria.
 */
Route::get('audit-logs', [AuditLogController::class, 'index'])->name('api.v1.audit-logs.index');
