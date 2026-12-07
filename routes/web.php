<?php

declare(strict_types=1);

use App\Http\Controllers\WebManifestController;
use Illuminate\Support\Facades\Route;

/*
 * Las dos SPA viven en el mismo dominio que la API, así que la sesión va en
 * cookie (Sanctum) y no hace falta CORS. React se encarga de sus rutas
 * internas; Laravel solo entrega el HTML base.
 *
 * Fuera de estas rutas: /api (API v1), /up (salud) y /sanctum (CSRF).
 */

// El navegador pide el manifest sin cookies: sin el grupo web no se abre una
// sesión (una fila en `sessions`) cada vez.
Route::get('/manifest.webmanifest', WebManifestController::class)
    ->withoutMiddleware('web')
    ->name('manifest');

Route::view('/portal/{path?}', 'portal')
    ->where('path', '.*')
    ->name('portal');

// Un archivo que no existe (un asset de /build que aún no se sube, un ícono)
// responde 404 y no la app con 200: el service worker guardaría ese HTML en
// lugar del JavaScript. Las rutas de React nunca terminan en extensión.
Route::view('/{path?}', 'admin')
    ->where('path', '^(?!api/|up$|sanctum/|portal|p/|build/)(?!.*\.[A-Za-z0-9]+$).*$')
    ->name('admin');
