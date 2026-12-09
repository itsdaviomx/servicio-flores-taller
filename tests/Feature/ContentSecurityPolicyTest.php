<?php

declare(strict_types=1);

use App\Support\FrontendBuild;
use Illuminate\Testing\TestResponse;

/*
 * Content-Security-Policy (docs/arquitectura.md, "Seguridad").
 */

beforeEach(function () {
    // Como en producción: sin servidor de Vite, salvo que la prueba lo arranque.
    $this->hotFile = sys_get_temp_dir().'/vite-hot-'.bin2hex(random_bytes(4));
    $this->app->instance(FrontendBuild::class, new FrontendBuild(public_path('build/manifest.json'), $this->hotFile));
});

afterEach(function () {
    if (is_file($this->hotFile)) {
        unlink($this->hotFile);
    }
});

/** @return array<string, string> directiva => fuentes */
function cspDirectivesOf(TestResponse $response): array
{
    $header = $response->headers->get('Content-Security-Policy');
    expect($header)->toBeString();

    $directives = [];

    foreach (explode(';', (string) $header) as $part) {
        [$name, $sources] = explode(' ', trim($part), 2) + [1 => ''];
        $directives[$name] = $sources;
    }

    return $directives;
}

it('protege las páginas con un nonce que coincide con el del HTML', function (string $path) {
    $response = $this->get($path)->assertOk();
    $csp = cspDirectivesOf($response);

    preg_match("/'nonce-([^']+)'/", $csp['script-src'], $match);
    $nonce = $match[1] ?? '';

    expect(strlen($nonce))->toBeGreaterThanOrEqual(32)
        ->and($csp)->toBe([
            'default-src' => "'self'",
            'script-src' => "'self' 'nonce-{$nonce}'",
            'style-src' => "'self' 'nonce-{$nonce}'",
            // blob: las fotos de la captura en campo que aún están en el iPad.
            'img-src' => "'self' blob:",
            'connect-src' => "'self'",
            'object-src' => "'none'",
            'base-uri' => "'self'",
            'form-action' => "'self'",
            'frame-ancestors' => "'none'",
        ]);

    // Vite lo lee de aquí para lo que inserta (estilos en desarrollo, precargas).
    $response->assertSee("<meta property=\"csp-nonce\" nonce=\"{$nonce}\">", escape: false);
})->with(['app interna' => '/', 'una ruta de la app' => '/ordenes/123', 'portal' => '/portal']);

it('usa un nonce distinto en cada petición', function () {
    $first = cspDirectivesOf($this->get('/'))['script-src'];
    $second = cspDirectivesOf($this->get('/'))['script-src'];

    expect($first)->not->toBe($second);
});

it('no deja cargar nada desde la API, errores incluidos', function () {
    $this->getJson('/api/v1/customers')
        ->assertUnauthorized()
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");

    $this->getJson('/api/v1/no-existe')
        ->assertNotFound()
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
});

it('permite el servidor de Vite y su websocket en desarrollo', function (string $hot, string $origin, string $socket) {
    file_put_contents($this->hotFile, $hot);

    $csp = cspDirectivesOf($this->get('/'));

    expect($csp['default-src'])->toBe("'self' {$origin}")
        ->and($csp['script-src'])->toStartWith("'self' {$origin} 'nonce-")
        ->and($csp['style-src'])->toStartWith("'self' {$origin} 'nonce-")
        ->and($csp['connect-src'])->toBe("'self' {$origin} {$socket}")
        ->and($csp['frame-ancestors'])->toBe("'none'");
})->with([
    'http' => ['http://localhost:5173', 'http://localhost:5173', 'ws://localhost:5173'],
    'https, con salto de línea' => ["https://taller.test:5173\n", 'https://taller.test:5173', 'wss://taller.test:5173'],
]);

it('deja la página de error de Laravel sin CSP solo en modo debug', function () {
    config(['app.debug' => false]);
    expect($this->get('/build/assets/no-existe.js')->assertNotFound()->headers->has('Content-Security-Policy'))->toBeTrue();

    // La página de depuración usa scripts en línea; en producción el debug está apagado.
    config(['app.debug' => true]);
    expect($this->get('/build/assets/no-existe.js')->assertNotFound()->headers->has('Content-Security-Policy'))->toBeFalse();
});
