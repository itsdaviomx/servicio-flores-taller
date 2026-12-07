<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\Ids;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    // 10:30 en el taller (UTC−6).
    $this->travelTo('2026-12-05 16:30:00');

    CustomerRecord::factory()->create(['id' => Ids::JUAN, 'name' => 'Juan Pérez']);
    VehicleRecord::factory()->create([
        'id' => Ids::VERSA, 'customer_id' => Ids::JUAN, 'make' => 'Nissan', 'model' => 'Versa', 'year' => 2019, 'plate' => 'TNM1234',
    ]);

    test()->putJson('/api/v1/quotes/'.Ids::QUOTE, [
        'vehicleId' => Ids::VERSA,
        'items' => [['description' => 'Reparación de cofre', 'unitPrice' => '3500']],
    ])->assertCreated();
});

function linkKey(int $n): string
{
    return sprintf('0193a6f7-0000-7000-8000-%012d', $n);
}

function createLink(string $uri): TestResponse
{
    return test()->postJson($uri, []);
}

/** La orden de la cotización: aceptada en persona y convertida. */
function convertLinkedQuote(): string
{
    $version = test()->getJson('/api/v1/quotes/'.Ids::QUOTE)->headers->get('ETag');

    test()->postJson('/api/v1/quotes/'.Ids::QUOTE.'/decisions', ['decision' => 'accepted'], [
        'If-Match' => $version, 'Idempotency-Key' => linkKey(901),
    ])->assertOk();

    return test()->postJson('/api/v1/quotes/'.Ids::QUOTE.'/work-order', [], ['Idempotency-Key' => linkKey(902)])
        ->assertCreated()
        ->json('data.id');
}

describe('POST /quotes/{id}/links', function () {
    it('genera el link: manda la cotización al cliente y el token sale una sola vez', function () {
        $response = createLink('/api/v1/quotes/'.Ids::QUOTE.'/links')->assertCreated();
        $id = $response->json('data.id');
        $url = $response->json('data.url');

        $response->assertHeader('Location', "http://localhost/api/v1/portal-links/{$id}")
            ->assertExactJson(['data' => [
                'id' => $id,
                'quoteId' => Ids::QUOTE,
                'workOrderId' => null,
                'active' => true,
                'createdAt' => '2026-12-05T16:30:00+00:00',
                'lastUsedAt' => null,
                'revokedAt' => null,
                'expiresAt' => null,
                'url' => $url,
            ]]);

        // El token va después de `#`: el navegador no se lo manda al servidor.
        expect($url)->toMatch('~^http://localhost/portal#[A-Za-z0-9_-]{43}$~');
        $token = substr($url, strlen('http://localhost/portal#'));

        // En la base solo queda el hash; el token no está en ninguna columna.
        expect(DB::table('portal_links')->where('id', $id)->value('token_hash'))->toBe(hash('sha256', $token));
        expect(json_encode(DB::table('portal_links')->get()))->not->toContain($token);
        expect(json_encode(DB::table('idempotency_keys')->get()))->not->toContain($token);

        $this->getJson("/api/v1/portal-links/{$id}")->assertOk()->assertJsonMissingPath('data.url');
        $this->getJson('/api/v1/quotes/'.Ids::QUOTE)
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.sentAt', '2026-12-05T16:30:00+00:00')
            ->assertJsonPath('data.version', 2)
            ->assertHeader('ETag', '"v2"');
    });

    it('un segundo link no vuelve a mandar ni cambia la versión', function () {
        createLink('/api/v1/quotes/'.Ids::QUOTE.'/links')->assertCreated();
        $this->travel(1)->hours();
        $second = createLink('/api/v1/quotes/'.Ids::QUOTE.'/links')->assertCreated();

        expect($second->json('data.url'))->not->toBe(createLink('/api/v1/quotes/'.Ids::QUOTE.'/links')->json('data.url'));
        $this->getJson('/api/v1/quotes/'.Ids::QUOTE)
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.sentAt', '2026-12-05T16:30:00+00:00');
    });

    it('no le manda al cliente una cotización vacía', function () {
        test()->putJson('/api/v1/quotes/'.Ids::OTHER_QUOTE, ['vehicleId' => Ids::VERSA])->assertCreated();

        createLink('/api/v1/quotes/'.Ids::OTHER_QUOTE.'/links')
            ->assertConflict()
            ->assertJsonPath('code', 'QUOTE_WITHOUT_ITEMS');

        expect(DB::table('portal_links')->count())->toBe(0);
        $this->getJson('/api/v1/quotes/'.Ids::OTHER_QUOTE)->assertJsonPath('data.status', 'draft');
    });

    it('responde 404 si la cotización no existe y rechaza campos en el cuerpo', function () {
        createLink('/api/v1/quotes/'.Ids::MISSING.'/links')->assertNotFound()->assertJsonPath('code', 'QUOTE_NOT_FOUND');

        $this->postJson('/api/v1/quotes/'.Ids::QUOTE.'/links', ['expiresAt' => '2027-01-01'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.expiresAt', ['Este campo no existe en este endpoint.']);
    });
});

describe('POST /work-orders/{id}/links', function () {
    it('genera el link de una orden sin cotización', function () {
        $order = test()->postJson('/api/v1/work-orders', ['vehicleId' => Ids::VERSA], ['Idempotency-Key' => linkKey(1)])
            ->assertCreated()
            ->json('data.id');

        createLink("/api/v1/work-orders/{$order}/links")
            ->assertCreated()
            ->assertJsonPath('data.workOrderId', $order)
            ->assertJsonPath('data.quoteId', null);
    });

    it('responde 404 si la orden no existe', function () {
        createLink('/api/v1/work-orders/'.Ids::MISSING.'/links')->assertNotFound()->assertJsonPath('code', 'WORK_ORDER_NOT_FOUND');
    });
});

describe('GET /quotes/{id}/links y /work-orders/{id}/links', function () {
    it('los dos listan los links de la cotización y los de su orden, el más nuevo primero', function () {
        $quoteLink = createLink('/api/v1/quotes/'.Ids::QUOTE.'/links')->json('data.id');
        $order = convertLinkedQuote();
        $this->travel(1)->hours();
        $orderLink = createLink("/api/v1/work-orders/{$order}/links")->json('data.id');

        foreach (['/api/v1/quotes/'.Ids::QUOTE.'/links', "/api/v1/work-orders/{$order}/links"] as $uri) {
            $this->getJson($uri)
                ->assertOk()
                ->assertJsonPath('data.*.id', [$orderLink, $quoteLink])
                ->assertJsonPath('meta.total', 2);
        }

        $this->getJson("/api/v1/work-orders/{$order}/links?sort=createdAt")->assertJsonPath('data.*.id', [$quoteLink, $orderLink]);
        $this->getJson("/api/v1/work-orders/{$order}/links?sort=lastUsedAt")->assertStatus(400)->assertJsonPath('code', 'INVALID_PARAMETER');
    });

    it('responde 404 si el trabajo no existe', function () {
        $this->getJson('/api/v1/quotes/'.Ids::MISSING.'/links')->assertNotFound();
        $this->getJson('/api/v1/work-orders/'.Ids::MISSING.'/links')->assertNotFound();
    });
});

describe('DELETE /portal-links/{id}', function () {
    it('revoca el link; revocarlo otra vez no cambia la fecha', function () {
        $id = createLink('/api/v1/quotes/'.Ids::QUOTE.'/links')->json('data.id');

        $this->deleteJson("/api/v1/portal-links/{$id}")->assertNoContent();
        $this->travel(1)->hours();
        $this->deleteJson("/api/v1/portal-links/{$id}")->assertNoContent();

        $this->getJson("/api/v1/portal-links/{$id}")
            ->assertJsonPath('data.active', false)
            ->assertJsonPath('data.revokedAt', '2026-12-05T16:30:00+00:00');
    });

    it('responde 404 si el link no existe', function () {
        $this->deleteJson('/api/v1/portal-links/'.Ids::MISSING)->assertNotFound()->assertJsonPath('code', 'PORTAL_LINK_NOT_FOUND');
        $this->getJson('/api/v1/portal-links/'.Ids::MISSING)->assertNotFound();
    });
});

it('vence 30 días después de entregar el carro', function () {
    $order = convertLinkedQuote();
    $id = createLink("/api/v1/work-orders/{$order}/links")->json('data.id');

    $this->postJson("/api/v1/work-orders/{$order}/status-changes", ['status' => 'delivered'], ['If-Match' => '"v1"'])->assertOk();

    $this->getJson("/api/v1/portal-links/{$id}")
        ->assertJsonPath('data.active', true)
        ->assertJsonPath('data.expiresAt', '2027-01-04T16:30:00+00:00');

    $this->travelTo('2027-01-04 16:30:00');
    $this->getJson("/api/v1/portal-links/{$id}")->assertJsonPath('data.active', false);

    // Un link nuevo ya nacería vencido.
    createLink("/api/v1/work-orders/{$order}/links")
        ->assertConflict()
        ->assertJsonPath('code', 'PORTAL_JOB_CLOSED');
    expect(DB::table('portal_links')->count())->toBe(1);
});

it('pide la sesión de la app', function () {
    auth('web')->logout();
    auth()->forgetGuards();

    createLink('/api/v1/quotes/'.Ids::QUOTE.'/links')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    $this->getJson('/api/v1/quotes/'.Ids::QUOTE.'/links')->assertUnauthorized();
});
