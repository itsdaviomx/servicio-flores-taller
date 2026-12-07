<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\FrontendBuild;

/*
 * La app interna como PWA: manifest, íconos y aviso de versión nueva
 * (docs/arquitectura.md, "PWA").
 */

beforeEach(function () {
    $this->buildDir = sys_get_temp_dir().'/frontend-build-'.bin2hex(random_bytes(4));
    mkdir($this->buildDir);

    // Un build publicado y sin servidor de Vite, como en producción.
    $this->publishBuild = function (string $manifest, bool $viteRunning = false): void {
        file_put_contents("{$this->buildDir}/manifest.json", $manifest);

        if ($viteRunning) {
            file_put_contents("{$this->buildDir}/hot", 'http://localhost:5173');
        }

        $this->app->instance(FrontendBuild::class, new FrontendBuild(
            "{$this->buildDir}/manifest.json",
            "{$this->buildDir}/hot",
        ));
    };
});

afterEach(function () {
    array_map(unlink(...), glob("{$this->buildDir}/*") ?: []);
    rmdir($this->buildDir);
});

it('entrega el manifest con el nombre de la configuración', function () {
    config(['workshop.name' => 'Hojalatería Demo del Centro', 'workshop.short_name' => 'Demo']);

    $response = $this->get('/manifest.webmanifest')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJson([
            'id' => '/',
            'name' => 'Hojalatería Demo del Centro',
            'short_name' => 'Demo',
            'lang' => 'es-MX',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
        ]);

    $icons = $response->json('icons');

    expect(array_column($icons, 'purpose'))->toContain('any', 'maskable');

    foreach ($icons as $icon) {
        expect(public_path($icon['src']))->toBeFile();
    }
});

it('no abre sesión al entregar el manifest (el navegador lo pide sin cookies)', function () {
    $response = $this->get('/manifest.webmanifest')->assertOk();

    expect($response->headers->getCookies())->toBe([]);
});

it('hace instalable la app interna y no el portal del cliente', function () {
    config(['workshop.short_name' => 'Demo']);

    $this->get('/ordenes')
        ->assertOk()
        ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', escape: false)
        ->assertSee('<link rel="apple-touch-icon" href="/app-icons/apple-touch-icon.png">', escape: false)
        ->assertSee('<meta name="apple-mobile-web-app-title" content="Demo">', escape: false);

    $this->get('/portal')
        ->assertOk()
        ->assertDontSee('rel="manifest"', escape: false);

    expect(public_path('sw.js'))->toBeFile()
        ->and(public_path('offline.html'))->toBeFile()
        ->and(public_path('app-icons/apple-touch-icon.png'))->toBeFile();
});

it('responde 404 a un archivo que no existe, no la app con 200', function (string $path) {
    // Si no, el service worker guardaría el HTML de la app en lugar del
    // JavaScript, y la app instalada no volvería a arrancar.
    $this->get($path)->assertNotFound()->assertDontSee('<div id="app"></div>', escape: false);
})->with([
    'asset que aún no se sube' => '/build/assets/main-NoExiste1.js',
    'hoja de estilos' => '/build/assets/app-NoExiste1.css',
    'ícono' => '/app-icons/icon-1024.png',
    'archivo en la raíz' => '/sw-viejo.js',
]);

it('sigue entregando la app en sus rutas sin extensión', function (string $path) {
    $this->get($path)->assertOk()->assertSee('<div id="app"></div>', escape: false);
})->with(['/', '/ordenes/01a24974-d942-7122-b5b5-57d2bc5b4c9f', '/catalogo/nuevo', '/cotizaciones/abc/editar']);

it('marca la página y cada respuesta de la API con la versión del build', function () {
    ($this->publishBuild)('{"resources/js/admin/main.tsx":{"file":"assets/main-a1.js"}}');
    $version = app(FrontendBuild::class)->version();

    expect($version)->toBeString()->not->toBe('');

    $this->get('/')->assertSee("<meta name=\"app-version\" content=\"{$version}\">", escape: false);

    // También en los errores: la app compara con cualquier respuesta.
    $this->getJson('/api/v1/customers')->assertUnauthorized()->assertHeader('X-App-Version', $version);
    $this->getJson('/api/v1/no-existe')->assertNotFound()->assertHeader('X-App-Version', $version);
    $this->get('/ordenes')->assertHeaderMissing('X-App-Version');
    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/session')
        ->assertOk()
        ->assertHeader('X-App-Version', $version);
});

it('cambia de versión cuando se publica otro build', function () {
    ($this->publishBuild)('{"resources/js/admin/main.tsx":{"file":"assets/main-a1.js"}}');
    $before = app(FrontendBuild::class)->version();

    ($this->publishBuild)('{"resources/js/admin/main.tsx":{"file":"assets/main-b2.js"}}');

    expect(app(FrontendBuild::class)->version())->not->toBe($before);
});

it('no marca versión en desarrollo, con el servidor de Vite', function () {
    ($this->publishBuild)('{}', viteRunning: true);

    $this->get('/')->assertOk()->assertDontSee('name="app-version"', escape: false);
    $this->getJson('/api/v1/customers')->assertHeaderMissing('X-App-Version');
});
