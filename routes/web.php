<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
 * Las dos SPA viven en el mismo dominio que la API, así que la sesión va en
 * cookie (Sanctum) y no hace falta CORS. React se encarga de sus rutas
 * internas; Laravel solo entrega el HTML base.
 *
 * Fuera de estas rutas: /api (API v1), /up (salud) y /sanctum (CSRF).
 */
Route::view('/portal/{path?}', 'portal')
    ->where('path', '.*')
    ->name('portal');

Route::view('/{path?}', 'admin')
    ->where('path', '^(?!api/|up$|sanctum/|portal|p/).*$')
    ->name('admin');
