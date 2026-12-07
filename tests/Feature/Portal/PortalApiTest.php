<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Ids;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;

beforeEach(function () {
    Storage::fake('local');
    $this->staff = User::factory()->create();
    $this->actingAs($this->staff, 'web');
    // 10:30 en el taller (UTC−6).
    $this->travelTo('2026-12-05 16:30:00');
    config(['workshop.name' => 'Hojalatería Ejemplo', 'workshop.phone' => '555 123 0101']);

    // Las SPA mandan su origen: sin él, Sanctum no abre la sesión.
    $this->withHeader('Referer', 'http://localhost/portal');

    CustomerRecord::factory()->create(['id' => Ids::JUAN, 'name' => 'Juan Pérez']);
    VehicleRecord::factory()->create([
        'id' => Ids::VERSA, 'customer_id' => Ids::JUAN, 'make' => 'Nissan', 'model' => 'Versa',
        'year' => 2019, 'color' => 'Rojo', 'plate' => 'TNM1234',
    ]);

    test()->putJson('/api/v1/quotes/'.Ids::QUOTE, [
        'vehicleId' => Ids::VERSA,
        'items' => [['description' => 'Reparación de cofre', 'unitPrice' => '3500']],
        'notes' => 'Incluye pintura del cofre',
        'internalNotes' => 'Mínimo 3000',
    ])->assertCreated();
});

function portalKey(int $n): string
{
    return sprintf('0193a6f8-0000-7000-8000-%012d', $n);
}

/** Genera el link como el taller y devuelve su URL (con el token). */
function portalUrl(string $uri): string
{
    test()->actingAs(test()->staff, 'web');

    return test()->postJson($uri, [])->assertCreated()->json('data.url');
}

function portalToken(string $url): string
{
    return (string) parse_url($url, PHP_URL_FRAGMENT);
}

/** El cliente abre la URL en su celular, sin sesión de la app: el portal manda el token. */
function enterPortal(string $url): TestResponse
{
    auth('web')->logout();
    auth()->forgetGuards();

    return test()->postJson('/api/v1/portal/session', ['token' => portalToken($url)]);
}

function portalJob(): TestResponse
{
    return test()->getJson('/api/v1/portal/job');
}

/** @param  array<string, mixed>  $body */
function portalDecide(array $body, ?string $version = '"v2"', ?string $key = null, array $headers = []): TestResponse
{
    return test()->postJson('/api/v1/portal/quote/decisions', $body, array_filter([
        'If-Match' => $version,
        'Idempotency-Key' => $key ?? portalKey(1),
        ...$headers,
    ]));
}

function staffOrder(): string
{
    test()->actingAs(test()->staff, 'web');

    return test()->postJson('/api/v1/work-orders', ['vehicleId' => Ids::VERSA], ['Idempotency-Key' => portalKey(900)])
        ->assertCreated()
        ->json('data.id');
}

describe('POST /portal/session', function () {
    it('cambia el token por una sesión que guarda solo el ID del link', function () {
        $url = portalUrl('/api/v1/quotes/'.Ids::QUOTE.'/links');

        enterPortal($url)->assertNoContent();

        $link = DB::table('portal_links')->first();
        expect(session('portal.link'))->toBe($link->id)
            ->and(json_encode(session()->all()))->not->toContain(portalToken($url))
            ->and($link->last_used_at)->toBe('2026-12-05 16:30:00');
    });

    it('un token que no sirve responde lo mismo, exista o no', function (string $token) {
        enterPortal("http://localhost/portal#{$token}")->assertUnauthorized()->assertJson([
            'code' => 'PORTAL_LINK_INVALID',
            'title' => 'Este link ya no sirve',
        ]);

        expect(session('portal.link'))->toBeNull();
    })->with([
        'con forma de token' => str_repeat('a', 43),
        'corto' => 'abc',
    ]);

    it('pide el token y limita los intentos', function () {
        $this->postJson('/api/v1/portal/session', [])->assertUnprocessable()->assertJsonPath('errors.token', ['Falta el token del link.']);

        foreach (range(1, 19) as $attempt) {
            $this->postJson('/api/v1/portal/session', ['token' => 'abc'])->assertUnauthorized();
        }

        $this->postJson('/api/v1/portal/session', ['token' => 'abc'])->assertTooManyRequests();
    });
});

describe('GET /portal/job', function () {
    it('sin link en la sesión responde 401, aunque haya sesión de la app', function () {
        portalJob()->assertUnauthorized()->assertJsonPath('code', 'PORTAL_LINK_INVALID');
    });

    it('la sesión del portal no abre la app', function () {
        enterPortal(portalUrl('/api/v1/quotes/'.Ids::QUOTE.'/links'));

        $this->getJson('/api/v1/quotes/'.Ids::QUOTE)->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    });

    it('muestra la cotización enviada, sin las notas internas', function () {
        enterPortal(portalUrl('/api/v1/quotes/'.Ids::QUOTE.'/links'));

        portalJob()
            ->assertOk()
            ->assertHeader('ETag', '"v2"')
            ->assertExactJson(['data' => [
                'workshop' => ['name' => 'Hojalatería Ejemplo', 'phone' => '5551230101'],
                'customerName' => 'Juan Pérez',
                'vehicle' => ['make' => 'Nissan', 'model' => 'Versa', 'year' => 2019, 'color' => 'Rojo', 'plate' => 'TNM1234'],
                'quote' => [
                    'number' => 'COT-2026-0001',
                    'status' => 'sent',
                    'issuedOn' => '2026-12-05',
                    'validUntil' => null,
                    'items' => [['description' => 'Reparación de cofre', 'quantity' => '1.00', 'unitPrice' => '3500.00', 'amount' => '3500.00']],
                    'subtotal' => '3500.00',
                    'discount' => '0.00',
                    'total' => '3500.00',
                    'notes' => 'Incluye pintura del cofre',
                    'version' => 2,
                    'decision' => null,
                    'decidedAt' => null,
                ],
                'workOrder' => null,
                'photos' => [],
                'expiresAt' => null,
            ]]);
    });

    it('cuando llega el carro muestra la orden: etapa, cuenta, historial visible y fotos marcadas', function () {
        $url = portalUrl('/api/v1/quotes/'.Ids::QUOTE.'/links');
        enterPortal($url);
        portalDecide(['decision' => 'accepted'])->assertOk();

        // El taller recibe el carro, cobra, avanza etapas y toma fotos.
        test()->actingAs(test()->staff, 'web');
        $order = $this->postJson('/api/v1/quotes/'.Ids::QUOTE.'/work-order', [], ['Idempotency-Key' => portalKey(10)])->json('data.id');
        $this->postJson("/api/v1/work-orders/{$order}/payments", ['amount' => '1000.00', 'method' => 'cash'], ['Idempotency-Key' => portalKey(11)])->assertCreated();
        $wrong = $this->postJson("/api/v1/work-orders/{$order}/payments", ['amount' => '500.00', 'method' => 'cash'], ['Idempotency-Key' => portalKey(12)])->json('data.id');
        $this->postJson("/api/v1/payments/{$wrong}/cancellation", ['reason' => 'Se capturó dos veces'], ['If-Match' => '"v1"'])->assertOk();

        $this->travel(1)->hours();
        $this->postJson("/api/v1/work-orders/{$order}/status-changes", ['status' => 'prep', 'note' => 'Pintor externo el lunes'], ['If-Match' => '"v1"'])->assertOk();
        $this->travel(1)->hours();
        $this->postJson("/api/v1/work-orders/{$order}/status-changes", [
            'status' => 'paint', 'holdReason' => 'parts', 'note' => 'Esperando la defensa', 'visibleToCustomer' => true,
        ], ['If-Match' => '"v2"'])->assertOk();

        $visible = uploadPortalPhoto("/api/v1/work-orders/{$order}/photos", ['kind' => 'intake', 'takenAt' => '2026-12-05T10:35:00-06:00'], 20);
        uploadPortalPhoto("/api/v1/work-orders/{$order}/photos", ['kind' => 'progress'], 21);
        $fromQuote = uploadPortalPhoto('/api/v1/quotes/'.Ids::QUOTE.'/photos', ['takenAt' => '2026-12-05T10:20:00-06:00'], 22);
        showToCustomer($visible);
        showToCustomer($fromQuote);

        enterPortal($url);
        $response = portalJob()->assertOk()->assertHeader('ETag', '"v3"');

        expect($response->json('data.quote'))->toMatchArray([
            'status' => 'accepted',
            'version' => 3,
            'decision' => 'accepted',
            'decidedAt' => '2026-12-05T16:30:00+00:00',
        ]);
        expect($response->json('data.workOrder'))->toBe([
            'number' => 'ORD-2026-0001',
            'status' => 'paint',
            'holdReason' => 'parts',
            'receivedAt' => '2026-12-05T16:30:00+00:00',
            'promisedOn' => null,
            'deliveredAt' => null,
            'items' => [['description' => 'Reparación de cofre', 'quantity' => '1.00', 'unitPrice' => '3500.00', 'amount' => '3500.00']],
            'subtotal' => '3500.00',
            'discount' => '0.00',
            'total' => '3500.00',
            // El pago cancelado no cuenta.
            'paid' => '1000.00',
            'balance' => '2500.00',
            'history' => [
                ['status' => 'received', 'holdReason' => null, 'note' => null, 'at' => '2026-12-05T16:30:00+00:00'],
                // La nota interna no sale.
                ['status' => 'prep', 'holdReason' => null, 'note' => null, 'at' => '2026-12-05T17:30:00+00:00'],
                ['status' => 'paint', 'holdReason' => 'parts', 'note' => 'Esperando la defensa', 'at' => '2026-12-05T18:30:00+00:00'],
            ],
        ]);
        // Solo las marcadas, de la cotización y de la orden, en el orden en que se tomaron.
        expect($response->json('data.photos.*.id'))->toBe([$fromQuote, $visible])
            ->and($response->json('data.photos.0'))->toMatchArray(['kind' => 'quote', 'takenAt' => '2026-12-05T16:20:00+00:00']);
    });

    it('una orden muestra la cotización de la que salió', function () {
        enterPortal(portalUrl('/api/v1/quotes/'.Ids::QUOTE.'/links'));
        portalDecide(['decision' => 'accepted'])->assertOk();
        test()->actingAs(test()->staff, 'web');
        $order = $this->postJson('/api/v1/quotes/'.Ids::QUOTE.'/work-order', [], ['Idempotency-Key' => portalKey(10)])->json('data.id');

        enterPortal(portalUrl("/api/v1/work-orders/{$order}/links"));

        portalJob()
            ->assertJsonPath('data.quote.number', 'COT-2026-0001')
            ->assertJsonPath('data.workOrder.number', 'ORD-2026-0001');
    });
});

describe('GET /portal/photos/{id}/file', function () {
    it('da solo las fotos marcadas de su trabajo', function () {
        $order = staffOrder();
        $visible = uploadPortalPhoto("/api/v1/work-orders/{$order}/photos", ['kind' => 'intake'], 20);
        $hidden = uploadPortalPhoto("/api/v1/work-orders/{$order}/photos", ['kind' => 'intake'], 21);
        showToCustomer($visible);

        // Otra orden, con su foto visible: no es de este link.
        $this->postJson('/api/v1/quotes/'.Ids::QUOTE.'/links', [])->assertCreated();
        $other = uploadPortalPhoto('/api/v1/quotes/'.Ids::QUOTE.'/photos', [], 22);
        showToCustomer($other);

        enterPortal(portalUrl("/api/v1/work-orders/{$order}/links"));

        $this->get("/api/v1/portal/photos/{$visible}/file?size=thumbnail")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Cache-Control', 'no-store, private');

        foreach ([$hidden, $other, Ids::MISSING] as $photo) {
            $this->getJson("/api/v1/portal/photos/{$photo}/file")->assertNotFound()->assertJsonPath('code', 'PHOTO_NOT_FOUND');
        }

        $this->getJson("/api/v1/portal/photos/{$visible}/file?size=huge")->assertStatus(400);
    });
});

describe('POST /portal/quote/decisions', function () {
    it('el cliente acepta la versión que vio y queda la evidencia', function () {
        enterPortal(portalUrl('/api/v1/quotes/'.Ids::QUOTE.'/links'));

        portalDecide(['decision' => 'accepted'], headers: ['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)'])
            ->assertOk()
            ->assertHeader('ETag', '"v3"')
            ->assertJsonPath('data.quote.status', 'accepted')
            ->assertJsonPath('data.quote.decision', 'accepted');

        expect((array) DB::table('quote_decisions')->first(['quote_version', 'decision', 'channel', 'reason', 'ip', 'user_agent']))->toBe([
            'quote_version' => 2,
            'decision' => 'accepted',
            'channel' => 'portal',
            'reason' => null,
            'ip' => '127.0.0.1',
            'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)',
        ]);
    });

    it('rechaza con motivo', function () {
        enterPortal(portalUrl('/api/v1/quotes/'.Ids::QUOTE.'/links'));

        portalDecide(['decision' => 'rejected', 'reason' => 'Me queda lejos'])
            ->assertOk()
            ->assertJsonPath('data.quote.status', 'rejected');

        expect(DB::table('quote_decisions')->value('reason'))->toBe('Me queda lejos');
    });

    it('si el taller cambió la cotización, no decide y responde 412', function () {
        enterPortal(portalUrl('/api/v1/quotes/'.Ids::QUOTE.'/links'));

        test()->actingAs(test()->staff, 'web');
        $this->json('PATCH', '/api/v1/quotes/'.Ids::QUOTE, ['discount' => '500'], [
            'CONTENT_TYPE' => 'application/merge-patch+json', 'If-Match' => '"v2"',
        ])->assertOk();

        portalDecide(['decision' => 'accepted'])->assertStatus(412)->assertJsonPath('code', 'PRECONDITION_FAILED');
        portalJob()->assertJsonPath('data.quote.status', 'sent')->assertJsonPath('data.quote.discount', '500.00');
    });

    it('pasada la vigencia no deja aceptar: 409 QUOTE_LOCKED y la cotización sigue igual', function () {
        $this->json('PATCH', '/api/v1/quotes/'.Ids::QUOTE, ['issuedOn' => '2026-12-01', 'validUntil' => '2026-12-04'], [
            'CONTENT_TYPE' => 'application/merge-patch+json', 'If-Match' => '"v1"',
        ])->assertOk();
        enterPortal(portalUrl('/api/v1/quotes/'.Ids::QUOTE.'/links'));

        portalDecide(['decision' => 'accepted'], version: '"v3"')
            ->assertConflict()
            ->assertJsonPath('code', 'QUOTE_LOCKED')
            ->assertJsonPath('detail', 'La cotización venció el 04/12/2026; ya no se puede aceptar ni rechazar.');

        portalJob()->assertJsonPath('data.quote.status', 'sent')->assertJsonPath('data.quote.validUntil', '2026-12-04');
        expect(DB::table('quote_decisions')->count())->toBe(0)
            ->and(DB::table('work_orders')->count())->toBe(0);
    });

    it('pide If-Match e Idempotency-Key, y valida con las reglas de la cotización', function () {
        enterPortal(portalUrl('/api/v1/quotes/'.Ids::QUOTE.'/links'));

        portalDecide(['decision' => 'accepted'], version: null)->assertStatus(428);
        $this->postJson('/api/v1/portal/quote/decisions', ['decision' => 'accepted'], ['If-Match' => '"v2"'])
            ->assertStatus(400)
            ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');
        portalDecide(['decision' => 'maybe'])->assertUnprocessable()->assertJsonPath('errors.decision.0', fn (string $message) => $message !== '');
        portalDecide(['decision' => 'accepted', 'quoteId' => Ids::OTHER_QUOTE])->assertUnprocessable()->assertJsonPath('errors.quoteId', ['Este campo no existe en este endpoint.']);
    });

    it('la misma clave repite la respuesta; las claves de un link no valen en otro', function () {
        test()->putJson('/api/v1/quotes/'.Ids::OTHER_QUOTE, [
            'vehicleId' => Ids::VERSA,
            'items' => [['description' => 'Pulido', 'unitPrice' => '650']],
        ])->assertCreated();
        $other = portalUrl('/api/v1/quotes/'.Ids::OTHER_QUOTE.'/links');

        enterPortal(portalUrl('/api/v1/quotes/'.Ids::QUOTE.'/links'));
        portalDecide(['decision' => 'accepted'], key: portalKey(5))->assertOk();
        portalDecide(['decision' => 'accepted'], key: portalKey(5))->assertOk()->assertHeader('Idempotent-Replayed', 'true');

        enterPortal($other);
        portalDecide(['decision' => 'accepted'], key: portalKey(5))
            ->assertOk()
            ->assertHeaderMissing('Idempotent-Replayed')
            ->assertJsonPath('data.quote.number', 'COT-2026-0002');
    });

    it('limita a 10 intentos por hora por link', function () {
        enterPortal(portalUrl('/api/v1/quotes/'.Ids::QUOTE.'/links'));

        foreach (range(1, 10) as $attempt) {
            portalDecide(['decision' => 'accepted'], version: '"v1"', key: portalKey($attempt))->assertStatus(412);
        }

        portalDecide(['decision' => 'accepted'], key: portalKey(11))
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS');
    });

    it('una orden sin cotización no tiene qué decidir', function () {
        enterPortal(portalUrl('/api/v1/work-orders/'.staffOrder().'/links'));

        portalDecide(['decision' => 'accepted'])->assertConflict()->assertJsonPath('code', 'PORTAL_WITHOUT_QUOTE');
    });
});

describe('vigencia del link', function () {
    it('revocarlo corta el portal que el cliente ya tiene abierto', function () {
        $url = portalUrl('/api/v1/quotes/'.Ids::QUOTE.'/links');
        enterPortal($url);
        portalJob()->assertOk();

        test()->actingAs(test()->staff, 'web');
        $this->deleteJson('/api/v1/portal-links/'.DB::table('portal_links')->value('id'))->assertNoContent();
        auth('web')->logout();
        auth()->forgetGuards();

        portalJob()->assertUnauthorized()->assertJsonPath('code', 'PORTAL_LINK_INVALID');
        enterPortal($url)->assertUnauthorized();
        expect(session('portal.link'))->toBeNull();
    });

    it('vence 30 días después de entregar el carro', function () {
        $order = staffOrder();
        $url = portalUrl("/api/v1/work-orders/{$order}/links");
        $this->postJson("/api/v1/work-orders/{$order}/status-changes", ['status' => 'delivered'], ['If-Match' => '"v1"'])->assertOk();

        enterPortal($url);
        portalJob()->assertOk()->assertJsonPath('data.expiresAt', '2027-01-04T16:30:00+00:00');

        $this->travelTo('2027-01-04 16:29:59');
        portalJob()->assertOk();

        $this->travelTo('2027-01-04 16:30:00');
        portalJob()->assertUnauthorized();
        enterPortal($url)->assertUnauthorized();
    });
});

/** @param  array<string, mixed>  $fields */
function uploadPortalPhoto(string $uri, array $fields, int $key): string
{
    test()->actingAs(test()->staff, 'web');

    return test()->post($uri, ['file' => UploadedFile::fake()->image('foto.jpg', 800, 600), ...$fields], [
        'Accept' => 'application/json',
        'Content-Type' => 'multipart/form-data',
        'Idempotency-Key' => portalKey($key),
    ])->assertCreated()->json('data.id');
}

function showToCustomer(string $photo): void
{
    test()->actingAs(test()->staff, 'web');
    test()->json('PATCH', "/api/v1/photos/{$photo}", ['visibleToCustomer' => true], ['CONTENT_TYPE' => 'application/merge-patch+json'])->assertOk();
}
