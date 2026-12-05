<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Support\Ids;
use Workshop\Catalog\Infrastructure\Persistence\ServiceRecord;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteRepository;
use Workshop\Quotes\Domain\QuoteTerms;
use Workshop\Quotes\Infrastructure\Persistence\QuoteRecord;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\VersionConflict;
use Workshop\Shared\Infrastructure\Persistence\DocumentSequence;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    // 12:00 en el taller (UTC−6).
    $this->travelTo('2026-12-04 18:00:00');

    CustomerRecord::factory()->create(['id' => Ids::JUAN, 'name' => 'Juan Pérez']);
    CustomerRecord::factory()->create(['id' => Ids::ANA, 'name' => 'Ana López']);
    VehicleRecord::factory()->create([
        'id' => Ids::VERSA, 'customer_id' => Ids::JUAN, 'make' => 'Nissan', 'model' => 'Versa', 'year' => 2019, 'plate' => 'TNM1234',
    ]);
    VehicleRecord::factory()->create([
        'id' => Ids::JETTA, 'customer_id' => Ids::ANA, 'make' => 'Volkswagen', 'model' => 'Jetta', 'year' => 2022, 'plate' => 'ABC1234',
    ]);
    ServiceRecord::factory()->create(['id' => Ids::PULIDO, 'name' => 'Pulido general', 'category' => 'Pulido', 'reference_price' => '1200.00']);
    ServiceRecord::factory()->create(['id' => Ids::COFRE, 'name' => 'Pintura de cofre', 'category' => 'Pintura', 'reference_price' => '3500.00']);
});

/** @param  array<string, mixed>  $body */
function putQuote(string $id, array $body = []): TestResponse
{
    return test()->putJson("/api/v1/quotes/{$id}", ['vehicleId' => Ids::VERSA, ...$body]);
}

/** @return array<string, string> */
function ifMatch(int $version): array
{
    return ['If-Match' => "\"v{$version}\""];
}

/** @param  array<string, mixed>  $changes */
function patchQuote(string $id, array $changes, ?int $version = 1): TestResponse
{
    return test()->json('PATCH', "/api/v1/quotes/{$id}", $changes, [
        'CONTENT_TYPE' => 'application/merge-patch+json',
        ...($version === null ? [] : ifMatch($version)),
    ]);
}

/** @param  list<array<string, mixed>>  $items */
function putItems(string $id, array $items, ?int $version = 1): TestResponse
{
    return test()->putJson("/api/v1/quotes/{$id}/items", ['items' => $items], $version === null ? [] : ifMatch($version));
}

$twoItems = [
    ['serviceId' => Ids::PULIDO, 'description' => 'Pulido general', 'unitPrice' => '1200.00'],
    ['description' => 'Reparación de defensa', 'quantity' => '2', 'unitPrice' => '850'],
];

describe('PUT /quotes/{id}', function () use ($twoItems) {
    it('crea un borrador con folio, cliente del vehículo, fecha del taller y totales', function () use ($twoItems) {
        putQuote(Ids::QUOTE, ['discount' => '150', 'validUntil' => '2026-12-19', 'items' => $twoItems])
            ->assertCreated()
            ->assertHeader('Location', 'http://localhost/api/v1/quotes/'.Ids::QUOTE)
            ->assertHeader('ETag', '"v1"')
            ->assertExactJson(['data' => [
                'id' => Ids::QUOTE,
                'number' => 'COT-2026-0001',
                'status' => 'draft',
                'customerId' => Ids::JUAN,
                'customerName' => 'Juan Pérez',
                'vehicleId' => Ids::VERSA,
                'vehicle' => ['make' => 'Nissan', 'model' => 'Versa', 'year' => 2019, 'plate' => 'TNM1234'],
                'issuedOn' => '2026-12-04',
                'validUntil' => '2026-12-19',
                'subtotal' => '2900.00',
                'discount' => '150.00',
                'total' => '2750.00',
                'notes' => null,
                'internalNotes' => null,
                'version' => 1,
                'sentAt' => null,
                'decidedAt' => null,
                'createdAt' => '2026-12-04T18:00:00+00:00',
                'updatedAt' => '2026-12-04T18:00:00+00:00',
                'items' => [
                    ['serviceId' => Ids::PULIDO, 'description' => 'Pulido general', 'quantity' => '1.00', 'unitPrice' => '1200.00', 'amount' => '1200.00'],
                    ['serviceId' => null, 'description' => 'Reparación de defensa', 'quantity' => '2.00', 'unitPrice' => '850.00', 'amount' => '1700.00'],
                ],
                'decision' => null,
                'workOrder' => null,
            ]]);
    });

    it('repetido igual responde 200 sin cambiar nada; con otros datos, 409', function () use ($twoItems) {
        putQuote(Ids::QUOTE, ['items' => $twoItems])->assertCreated();

        putQuote(Ids::QUOTE, ['items' => $twoItems])
            ->assertOk()
            ->assertHeader('ETag', '"v1"')
            ->assertJsonPath('data.number', 'COT-2026-0001');

        putQuote(Ids::QUOTE, ['items' => [$twoItems[0]]])
            ->assertConflict()
            ->assertJsonPath('code', 'QUOTE_ALREADY_EXISTS');

        $this->assertDatabaseCount('quotes', 1);
    });

    it('fecha y folio siguen el día del taller, no el del servidor', function () {
        // 21:00 del 31 de diciembre en Puebla; ya es 1 de enero en UTC.
        $this->travelTo('2027-01-01 03:00:00');
        putQuote(Ids::QUOTE)->assertJsonPath('data.issuedOn', '2026-12-31')->assertJsonPath('data.number', 'COT-2026-0001');

        $this->travelTo('2027-01-01 18:00:00');
        putQuote(Ids::OTHER_QUOTE)->assertJsonPath('data.issuedOn', '2027-01-01')->assertJsonPath('data.number', 'COT-2027-0001');
    });

    it('rechaza tipos y campos que no existen, también dentro de las partidas', function () {
        putQuote(Ids::QUOTE, [
            'status' => 'accepted',
            'discount' => 150,
            'items' => [['description' => 'Pulido', 'unitPrice' => 1200, 'price' => '1200'], 'Pulido'],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonPath('errors', [
                'discount' => ['Envía el importe como texto, por ejemplo "250.00".'],
                'items.1' => ['Cada partida debe ser un objeto.'],
                'items.0.unitPrice' => ['Envía el importe como texto, por ejemplo "1250.00".'],
                'status' => ['Este campo no existe en este endpoint.'],
                'items.0.price' => ['Este campo no existe en una partida.'],
            ]);
    });

    it('las partidas son una lista, no un objeto', function () {
        putQuote(Ids::QUOTE, ['items' => ['a' => ['description' => 'Pulido', 'unitPrice' => '1']]])
            ->assertUnprocessable()
            ->assertJsonPath('errors.items', ['Debe ser una lista.']);
    });

    it('reporta las reglas del negocio con la posición de la partida', function () {
        putQuote(Ids::QUOTE, [
            'vehicleId' => Ids::AVEO,
            'items' => [['description' => 'Pulido', 'unitPrice' => '1200'], ['serviceId' => Ids::MISSING, 'description' => ' ', 'unitPrice' => '-1']],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'items.1.serviceId' => ['El servicio no existe o fue dado de baja.'],
                'items.1.description' => ['Falta la descripción.'],
                'items.1.unitPrice' => ['El precio no puede ser negativo.'],
                'vehicleId' => ['El vehículo no existe o fue dado de baja.'],
            ]);

        $this->assertDatabaseCount('quotes', 0);
        $this->assertDatabaseCount('document_sequences', 0);
    });

    it('no cotiza un vehículo dado de baja', function () {
        VehicleRecord::query()->whereKey(Ids::JETTA)->delete();

        putQuote(Ids::QUOTE, ['vehicleId' => Ids::JETTA])
            ->assertUnprocessable()
            ->assertJsonPath('errors.vehicleId', ['El vehículo no existe o fue dado de baja.']);
    });
});

it('POST /quotes crea con un ID del servidor', function () {
    $response = $this->postJson('/api/v1/quotes', ['vehicleId' => Ids::JETTA])->assertCreated();
    $id = $response->json('data.id');

    $response
        ->assertHeader('Location', "http://localhost/api/v1/quotes/{$id}")
        ->assertJsonPath('data.customerName', 'Ana López')
        ->assertJsonPath('data.items', []);
});

describe('GET /quotes/{id}', function () use ($twoItems) {
    it('devuelve el detalle con sus partidas en orden y el ETag', function () use ($twoItems) {
        putQuote(Ids::QUOTE, ['items' => $twoItems]);

        $this->getJson('/api/v1/quotes/'.Ids::QUOTE)
            ->assertOk()
            ->assertHeader('ETag', '"v1"')
            ->assertJsonPath('data.items.0.description', 'Pulido general')
            ->assertJsonPath('data.items.1.description', 'Reparación de defensa');
    });

    it('responde 404 con código propio', function () {
        $this->getJson('/api/v1/quotes/'.Ids::MISSING)
            ->assertNotFound()
            ->assertJsonPath('code', 'QUOTE_NOT_FOUND');
    });

    it('conserva el nombre del cliente aunque después se dé de baja', function () {
        putQuote(Ids::QUOTE);
        CustomerRecord::query()->whereKey(Ids::JUAN)->delete();

        $this->getJson('/api/v1/quotes/'.Ids::QUOTE)->assertOk()->assertJsonPath('data.customerName', 'Juan Pérez');
    });
});

describe('GET /quotes', function () {
    beforeEach(function () {
        putQuote(Ids::QUOTE, ['items' => [['description' => 'Pulido', 'unitPrice' => '3000']]]);
        $this->travelTo('2026-12-05 18:00:00');
        putQuote(Ids::OTHER_QUOTE, ['vehicleId' => Ids::JETTA, 'items' => [['description' => 'Cofre', 'unitPrice' => '1000']]]);
    });

    /** @return list<string> */
    function quoteNumbers(TestResponse $response): array
    {
        return array_column($response->json('data'), 'number');
    }

    it('lista de la más reciente a la más antigua, sin partidas', function () {
        $response = $this->getJson('/api/v1/quotes')->assertOk()->assertJsonPath('meta.total', 2);

        expect(quoteNumbers($response))->toBe(['COT-2026-0002', 'COT-2026-0001'])
            ->and($response->json('data.0'))->not->toHaveKey('items');
    });

    it('filtra por estado, cliente y vehículo', function () {
        QuoteRecord::query()->whereKey(Ids::QUOTE)->update(['status' => 'sent']);

        expect(quoteNumbers($this->getJson('/api/v1/quotes?filter[status]=sent')))->toBe(['COT-2026-0001'])
            ->and(quoteNumbers($this->getJson('/api/v1/quotes?filter[customerId]='.Ids::ANA)))->toBe(['COT-2026-0002'])
            ->and(quoteNumbers($this->getJson('/api/v1/quotes?filter[vehicleId]='.Ids::VERSA)))->toBe(['COT-2026-0001']);
    });

    it('busca por folio, cliente o placas con guiones', function (string $q, array $expected) {
        expect(quoteNumbers($this->getJson('/api/v1/quotes?q='.urlencode($q))))->toBe($expected);
    })->with([
        'folio' => ['0002', ['COT-2026-0002']],
        'cliente' => ['pérez', ['COT-2026-0001']],
        'placas' => ['tnm-12', ['COT-2026-0001']],
    ]);

    it('ordena por total', function () {
        expect(quoteNumbers($this->getJson('/api/v1/quotes?sort=total')))->toBe(['COT-2026-0002', 'COT-2026-0001']);
    });

    it('rechaza filtros inválidos', function (string $query, string $parameter) {
        $this->getJson("/api/v1/quotes?{$query}")
            ->assertBadRequest()
            ->assertJsonPath('code', 'INVALID_PARAMETER')
            ->assertJsonStructure(['errors' => [$parameter]]);
    })->with([
        'estado' => ['filter[status]=aprobada', 'filter[status]'],
        'cliente' => ['filter[customerId]=juan', 'filter[customerId]'],
        'campo' => ['filter[total]=5', 'filter[total]'],
        'orden' => ['sort=customerName', 'sort'],
    ]);
});

describe('PATCH /quotes/{id}', function () use ($twoItems) {
    beforeEach(fn () => putQuote(Ids::QUOTE, ['items' => $twoItems, 'notes' => 'Incluye pulido']));

    it('cambia condiciones, recalcula y sube la versión', function () {
        patchQuote(Ids::QUOTE, ['discount' => '400', 'notes' => null, 'internalNotes' => 'Cliente frecuente'])
            ->assertOk()
            ->assertHeader('ETag', '"v2"')
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.total', '2500.00')
            ->assertJsonPath('data.notes', null)
            ->assertJsonPath('data.internalNotes', 'Cliente frecuente')
            ->assertJsonPath('data.items.1.amount', '1700.00');
    });

    it('sin If-Match responde 428 antes de validar el cuerpo', function () {
        patchQuote(Ids::QUOTE, ['discount' => 5], version: null)
            ->assertStatus(428)
            ->assertJsonPath('code', 'PRECONDITION_REQUIRED');
    });

    it('con una versión vieja o un If-Match que no es ETag responde 412', function () {
        patchQuote(Ids::QUOTE, ['notes' => 'Primera'])->assertOk();

        patchQuote(Ids::QUOTE, ['notes' => 'Segunda'])
            ->assertStatus(412)
            ->assertJsonPath('code', 'PRECONDITION_FAILED')
            ->assertJsonPath('detail', 'La cotización cambió mientras lo editabas (tenías la versión 1; ahora es la 2). Vuelve a cargar la versión actual.');

        $this->json('PATCH', '/api/v1/quotes/'.Ids::QUOTE, ['notes' => 'x'], ['CONTENT_TYPE' => 'application/merge-patch+json', 'If-Match' => '*'])
            ->assertStatus(412)
            ->assertJsonPath('code', 'PRECONDITION_FAILED');
    });

    it('el vehículo y el estado no se cambian por PATCH', function () {
        patchQuote(Ids::QUOTE, ['vehicleId' => Ids::JETTA, 'status' => 'accepted'])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'vehicleId' => ['Este campo no existe en este endpoint.'],
                'status' => ['Este campo no existe en este endpoint.'],
            ]);
    });

    it('con items reemplaza las partidas en el mismo guardado', function () {
        patchQuote(Ids::QUOTE, [
            'discount' => '50',
            'items' => [['description' => 'Pulido de faros', 'quantity' => '2', 'unitPrice' => '150']],
        ])
            ->assertOk()
            ->assertHeader('ETag', '"v2"')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.amount', '300.00')
            ->assertJsonPath('data.subtotal', '300.00')
            ->assertJsonPath('data.total', '250.00')
            ->assertJsonPath('data.notes', 'Incluye pulido');
    });

    it('items debe ser la lista completa de partidas válidas', function () {
        patchQuote(Ids::QUOTE, ['items' => null])
            ->assertUnprocessable()
            ->assertJsonPath('errors.items', ['Debe ser una lista.']);

        patchQuote(Ids::QUOTE, ['items' => [['description' => 'Pulido', 'unitPrice' => '10', 'price' => '9']]])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['items.0.price' => ['Este campo no existe en una partida.']]);

        $this->assertSame(1, QuoteRecord::query()->findOrFail(Ids::QUOTE)->version);
    });

    it('valida las reglas con el resultado del cambio', function () {
        patchQuote(Ids::QUOTE, ['validUntil' => '2026-12-01', 'discount' => '3000'])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'validUntil' => ['La vigencia no puede ser anterior a la fecha de la cotización.'],
                'discount' => ['El descuento (3000.00) no puede ser mayor que el subtotal (2900.00).'],
            ]);
    });

    it('una cotización aceptada ya no cambia', function () {
        QuoteRecord::query()->whereKey(Ids::QUOTE)->update(['status' => 'accepted']);

        patchQuote(Ids::QUOTE, ['notes' => 'Otra'])
            ->assertConflict()
            ->assertJsonPath('code', 'QUOTE_LOCKED')
            ->assertJsonPath('detail', 'La cotización ya está aceptada; no se puede cambiar.');
    });
});

describe('PUT /quotes/{id}/items', function () use ($twoItems) {
    beforeEach(fn () => putQuote(Ids::QUOTE, ['items' => $twoItems, 'discount' => '100']));

    it('reemplaza todas las partidas y recalcula', function () {
        putItems(Ids::QUOTE, [
            ['serviceId' => Ids::COFRE, 'description' => 'Pintura de cofre', 'unitPrice' => '3500.00'],
        ])
            ->assertOk()
            ->assertHeader('ETag', '"v2"')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.subtotal', '3500.00')
            ->assertJsonPath('data.total', '3400.00');

        $this->assertDatabaseCount('quote_items', 1);
    });

    it('exige la lista completa e If-Match', function () {
        $this->putJson('/api/v1/quotes/'.Ids::QUOTE.'/items', [], ifMatch(1))
            ->assertUnprocessable()
            ->assertJsonPath('errors.items', ['Este campo debe enviarse.']);

        putItems(Ids::QUOTE, [], version: null)->assertStatus(428);
    });

    it('si el descuento ya no cabe, lo dice en las partidas', function () {
        putItems(Ids::QUOTE, [['description' => 'Pulido de faros', 'unitPrice' => '80']])
            ->assertUnprocessable()
            ->assertJsonPath('errors.items', ['El descuento (100.00) no puede ser mayor que el subtotal (80.00).']);
    });
});

describe('DELETE /quotes/{id}', function () {
    beforeEach(fn () => putQuote(Ids::QUOTE));

    it('da de baja un borrador; su ID ya no se reutiliza', function () {
        $this->deleteJson('/api/v1/quotes/'.Ids::QUOTE, [], ifMatch(1))->assertNoContent();

        $this->getJson('/api/v1/quotes/'.Ids::QUOTE)->assertNotFound();
        $this->deleteJson('/api/v1/quotes/'.Ids::QUOTE, [], ifMatch(1))->assertNotFound();
        putQuote(Ids::QUOTE)->assertConflict()->assertJsonPath('code', 'QUOTE_DELETED');
        $this->assertSoftDeleted('quotes', ['id' => Ids::QUOTE]);
    });

    it('lo enviado al cliente no se da de baja', function () {
        QuoteRecord::query()->whereKey(Ids::QUOTE)->update(['status' => 'sent']);

        $this->deleteJson('/api/v1/quotes/'.Ids::QUOTE, [], ifMatch(1))
            ->assertConflict()
            ->assertJsonPath('code', 'QUOTE_NOT_DRAFT');
    });

    it('exige If-Match', function () {
        $this->deleteJson('/api/v1/quotes/'.Ids::QUOTE)->assertStatus(428);
    });
});

describe('persistencia', function () {
    it('el repositorio no guarda encima de una versión que otra petición ya cambió', function () {
        putQuote(Ids::QUOTE);
        $repository = app(QuoteRepository::class);
        $id = QuoteId::fromString(Ids::QUOTE);

        $first = $repository->find($id);
        $second = $repository->find($id);
        $first?->changeTerms(new QuoteTerms(CalendarDate::fromString('2026-12-04'), notes: 'Primera'));
        $second?->changeTerms(new QuoteTerms(CalendarDate::fromString('2026-12-04'), discount: Money::zero(), notes: 'Segunda'));

        $repository->save($first);

        expect(fn () => $repository->save($second))->toThrow(VersionConflict::class);
        expect(QuoteRecord::query()->find(Ids::QUOTE)?->notes)->toBe('Primera');
    });

    it('los folios son consecutivos por serie', function () {
        $sequence = app(DocumentSequence::class);

        expect([$sequence->next('quotes-2026'), $sequence->next('quotes-2026'), $sequence->next('quotes-2027')])->toBe([1, 2, 1]);
    });
});
