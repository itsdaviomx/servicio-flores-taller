<?php

declare(strict_types=1);

it('entrega la app interna en sus rutas', function (string $path) {
    $this->get($path)
        ->assertOk()
        ->assertSee('<div id="app"></div>', escape: false)
        ->assertSee('noindex', escape: false);
})->with(['/', '/cotizaciones', '/clientes/123']);

it('entrega el portal del cliente en sus rutas', function (string $path) {
    $this->get($path)
        ->assertOk()
        ->assertSee('<meta name="referrer" content="no-referrer">', escape: false);
})->with(['/portal', '/portal/cotizacion']);

it('no confunde la API con la app interna', function () {
    $this->getJson('/api/v1/no-existe')->assertNotFound();
});
