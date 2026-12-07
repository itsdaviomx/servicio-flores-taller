<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
 * Contrato común de toda la API (docs/api.md): errores RFC 9457,
 * cabeceras, tipos de contenido y rutas inexistentes.
 */

it('pide iniciar sesión, con un Problem Details', function (string $method, string $uri) {
    $this->json($method, $uri)
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson([
            'type' => config('app.url').'/errors/unauthenticated',
            'status' => 401,
            'code' => 'UNAUTHENTICATED',
        ])
        ->assertJsonStructure(['type', 'title', 'status', 'code', 'correlationId']);
})->with([
    ['GET', '/api/v1/customers'],
    ['POST', '/api/v1/customers'],
    ['GET', '/api/v1/vehicles'],
    ['GET', '/api/v1/session'],
]);

it('pide iniciar sesión también si la URL se abre desde la barra del navegador', function (string $uri) {
    // Sin Referer ni Origin, Sanctum no usa la sesión. Antes esto daba 500:
    // Laravel buscaba una ruta `login` para redirigir, y no existe.
    $this->get($uri, ['Accept' => 'text/html,application/xhtml+xml'])
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson(['status' => 401, 'code' => 'UNAUTHENTICATED']);
})->with([
    'una lista' => '/api/v1/customers',
    'el archivo de una foto' => '/api/v1/photos/01a2499d-f217-78b4-a6ef-9a65e53d60f4/file',
]);

it('agrega cabeceras de seguridad y prohíbe guardar la API en caché', function () {
    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/customers')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('pide HTTPS por un año solo en respuestas por HTTPS', function () {
    $this->get('https://localhost/up')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000');

    $this->get('http://localhost/up')
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('reutiliza un X-Correlation-Id válido y descarta uno inválido', function () {
    $user = User::factory()->create();
    $received = '0193A6F0-AAAA-7000-8000-000000000001';

    $kept = $this->actingAs($user)->getJson('/api/v1/customers', ['X-Correlation-Id' => $received]);
    $replaced = $this->actingAs($user)->getJson('/api/v1/customers', ['X-Correlation-Id' => "x\nlog falso"]);

    $kept->assertHeader('X-Correlation-Id', strtolower($received));
    expect($replaced->headers->get('X-Correlation-Id'))
        ->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/');
});

describe('tipos de contenido', function () {
    beforeEach(fn () => $this->actingAs(User::factory()->create()));

    it('exige application/json en POST y PUT', function (string $method, string $uri) {
        $this->call($method, $uri, ['name' => 'Juan'], server: ['HTTP_ACCEPT' => 'application/json'])
            ->assertStatus(415)
            ->assertHeader('Accept', 'application/json')
            ->assertJson(['code' => 'UNSUPPORTED_MEDIA_TYPE']);
    })->with([
        ['POST', '/api/v1/customers'],
        ['PUT', '/api/v1/customers/0193a6f0-0000-7000-8000-000000000001'],
    ]);

    it('exige application/merge-patch+json en PATCH', function () {
        $this->patchJson('/api/v1/customers/0193a6f0-0000-7000-8000-000000000001', ['name' => 'Juan'])
            ->assertStatus(415)
            ->assertHeader('Accept', 'application/merge-patch+json');
    });

    it('rechaza un cuerpo que no es un objeto JSON', function (string $body) {
        $this->call('POST', '/api/v1/customers', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], content: $body)
            ->assertStatus(400)
            ->assertJson(['code' => 'MALFORMED_REQUEST']);
    })->with([
        'JSON roto' => '{"name":',
        'arreglo' => '["Juan"]',
        'texto' => '"Juan"',
    ]);

    it('responde 413 a un cuerpo más grande de lo que PHP acepta', function () {
        $tooLarge = (string) (2 * 1024 ** 3);

        $this->call('POST', '/api/v1/work-orders/0193a6f0-0000-7000-8000-000000000001/photos', server: [
            'CONTENT_TYPE' => 'multipart/form-data; boundary=x',
            'CONTENT_LENGTH' => $tooLarge,
            'HTTP_ACCEPT' => 'application/json',
        ])
            ->assertStatus(413)
            ->assertJson(['code' => 'PAYLOAD_TOO_LARGE']);
    });
});

describe('rutas', function () {
    beforeEach(fn () => $this->actingAs(User::factory()->create()));

    it('responde 404 a un ID que no es UUID', function () {
        $this->getJson('/api/v1/customers/123')
            ->assertNotFound()
            ->assertJson(['code' => 'NOT_FOUND']);
    });

    it('responde 405 con los métodos permitidos', function () {
        $response = $this->deleteJson('/api/v1/customers')
            ->assertStatus(405)
            ->assertJson(['code' => 'METHOD_NOT_ALLOWED']);

        expect($response->headers->get('Allow'))->toContain('GET')->toContain('POST');
    });

    it('no filtra detalles internos en un error inesperado', function () {
        Route::middleware('api')->get('api/v1/_prueba-error', fn () => throw new RuntimeException('detalle interno secreto'));

        $response = $this->getJson('/api/v1/_prueba-error')
            ->assertStatus(500)
            ->assertJson(['code' => 'INTERNAL_ERROR']);

        expect($response->getContent())->not->toContain('secreto')->not->toContain('RuntimeException');
    });
});
