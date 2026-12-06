<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Support\Ids;
use Workshop\Catalog\Infrastructure\Persistence\ServiceRecord;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;
use Workshop\WorkOrders\Infrastructure\Persistence\WorkOrderStatusChangeRecord;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    // 10:30 en el taller (UTC−6).
    $this->travelTo('2026-12-05 16:30:00');

    CustomerRecord::factory()->create(['id' => Ids::JUAN, 'name' => 'Juan Pérez']);
    CustomerRecord::factory()->create(['id' => Ids::ANA, 'name' => 'Ana López']);
    VehicleRecord::factory()->create([
        'id' => Ids::VERSA, 'customer_id' => Ids::JUAN, 'make' => 'Nissan', 'model' => 'Versa', 'year' => 2019, 'plate' => 'TNM1234',
    ]);
    VehicleRecord::factory()->create([
        'id' => Ids::JETTA, 'customer_id' => Ids::ANA, 'make' => 'Volkswagen', 'model' => 'Jetta', 'year' => 2022, 'plate' => 'ABC1234',
    ]);
    ServiceRecord::factory()->create(['id' => Ids::PULIDO, 'name' => 'Pulido general', 'category' => 'Pulido', 'reference_price' => '1200.00']);
});

/** Una clave de idempotencia distinta por número. */
function orderKey(int $n = 1): string
{
    return sprintf('0193a6f2-0000-7000-8000-%012d', $n);
}

/** @param  array<string, mixed>  $body */
function openOrder(array $body = [], int $key = 1): TestResponse
{
    return test()->postJson('/api/v1/work-orders', ['vehicleId' => Ids::VERSA, ...$body], ['Idempotency-Key' => orderKey($key)]);
}

/** @param  array<string, mixed>  $reception */
function convertQuote(array $reception = [], int $key = 1, string $quote = Ids::QUOTE): TestResponse
{
    return test()->postJson("/api/v1/quotes/{$quote}/work-order", $reception, ['Idempotency-Key' => orderKey($key)]);
}

/** @param  array<string, mixed>  $body */
function moveOrder(string $id, array $body, int $version): TestResponse
{
    return test()->postJson("/api/v1/work-orders/{$id}/status-changes", $body, ['If-Match' => "\"v{$version}\""]);
}

/** @param  array<string, mixed>  $changes */
function patchOrder(string $id, array $changes, ?int $version): TestResponse
{
    return test()->json('PATCH', "/api/v1/work-orders/{$id}", $changes, [
        'CONTENT_TYPE' => 'application/merge-patch+json',
        ...($version === null ? [] : ['If-Match' => "\"v{$version}\""]),
    ]);
}

/** Cotización con dos partidas y descuento, aceptada en persona. */
function acceptedQuoteViaApi(): void
{
    test()->putJson('/api/v1/quotes/'.Ids::QUOTE, [
        'vehicleId' => Ids::VERSA,
        'discount' => '200',
        'items' => [
            ['serviceId' => Ids::PULIDO, 'description' => 'Pulido general', 'unitPrice' => '1200'],
            ['description' => 'Reparación de cofre', 'unitPrice' => '3500'],
        ],
    ])->assertCreated();

    test()->postJson('/api/v1/quotes/'.Ids::QUOTE.'/decisions', ['decision' => 'accepted'], [
        'If-Match' => '"v1"',
        'Idempotency-Key' => orderKey(99),
    ])->assertOk();
}

describe('POST /work-orders', function () {
    it('abre la orden recibida con folio, cliente del vehículo y recepción', function () {
        $response = openOrder([
            'promisedOn' => '2026-12-12',
            'mileage' => 84500,
            'fuelEighths' => 4,
            'existingDamage' => 'Rayón en la puerta trasera',
            'belongings' => 'Gato y llanta de refacción',
            'items' => [['description' => 'Pulido de faros', 'quantity' => '2', 'unitPrice' => '350']],
        ])->assertCreated()->assertHeader('ETag', '"v1"');

        $id = $response->json('data.id');

        $response->assertHeader('Location', "http://localhost/api/v1/work-orders/{$id}")
            ->assertExactJson(['data' => [
                'id' => $id,
                'number' => 'ORD-2026-0001',
                'status' => 'received',
                'holdReason' => null,
                'quoteId' => null,
                'quoteNumber' => null,
                'customerId' => Ids::JUAN,
                'customerName' => 'Juan Pérez',
                'vehicleId' => Ids::VERSA,
                'vehicle' => ['make' => 'Nissan', 'model' => 'Versa', 'year' => 2019, 'plate' => 'TNM1234'],
                'receivedAt' => '2026-12-05T16:30:00+00:00',
                'promisedOn' => '2026-12-12',
                'deliveredAt' => null,
                'mileage' => 84500,
                'fuelEighths' => 4,
                'existingDamage' => 'Rayón en la puerta trasera',
                'belongings' => 'Gato y llanta de refacción',
                'subtotal' => '700.00',
                'discount' => '0.00',
                'total' => '700.00',
                'paid' => '0.00',
                'balance' => '700.00',
                'atCollaborator' => null,
                'notes' => null,
                'version' => 1,
                'createdAt' => '2026-12-05T16:30:00+00:00',
                'updatedAt' => '2026-12-05T16:30:00+00:00',
                'items' => [
                    ['serviceId' => null, 'description' => 'Pulido de faros', 'quantity' => '2.00', 'unitPrice' => '350.00', 'amount' => '700.00'],
                ],
            ]]);

        $this->getJson("/api/v1/work-orders/{$id}/status-changes")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0', [
                'fromStatus' => null,
                'toStatus' => 'received',
                'holdReason' => null,
                'note' => null,
                'visibleToCustomer' => false,
                'changedAt' => '2026-12-05T16:30:00+00:00',
            ]);
    });

    it('exige Idempotency-Key y, repetida, no abre otra orden', function () {
        $this->postJson('/api/v1/work-orders', ['vehicleId' => Ids::VERSA])
            ->assertBadRequest()
            ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');

        $first = openOrder()->assertCreated();

        openOrder()
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertHeader('Location', $first->headers->get('Location'))
            ->assertJsonPath('data.id', $first->json('data.id'));

        openOrder(key: 2)->assertCreated()->assertJsonPath('data.number', 'ORD-2026-0002');

        $this->assertDatabaseCount('work_orders', 2);
    });

    it('valida tipos, campos y reglas', function () {
        openOrder(['mileage' => '84500', 'fuelEighths' => 4.5, 'status' => 'paint', 'items' => [['price' => '100']]])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'mileage' => ['Debe ser un número entero.'],
                'fuelEighths' => ['Debe ser un número entero.'],
                'status' => ['Este campo no existe en este endpoint.'],
                'items.0.price' => ['Este campo no existe en una partida.'],
            ]);

        openOrder(['vehicleId' => Ids::MISSING, 'fuelEighths' => 9, 'promisedOn' => '12/12/2026'])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'vehicleId' => ['El vehículo no existe o fue dado de baja.'],
                'promisedOn' => ['"12/12/2026" no es una fecha válida: usa AAAA-MM-DD.'],
                'fuelEighths' => ['La gasolina va en octavos: de 0 (vacío) a 8 (lleno).'],
            ]);

        $this->assertDatabaseCount('work_orders', 0);
    });
});

describe('POST /quotes/{id}/work-order', function () {
    it('convierte la cotización aceptada: copia partidas y descuento, y la cotización la muestra', function () {
        acceptedQuoteViaApi();

        $response = convertQuote(['mileage' => 61000, 'belongings' => 'Silla para bebé'])
            ->assertCreated()
            ->assertJsonPath('data.quoteId', Ids::QUOTE)
            ->assertJsonPath('data.quoteNumber', 'COT-2026-0001')
            ->assertJsonPath('data.customerId', Ids::JUAN)
            ->assertJsonPath('data.mileage', 61000)
            ->assertJsonPath('data.subtotal', '4700.00')
            ->assertJsonPath('data.discount', '200.00')
            ->assertJsonPath('data.total', '4500.00')
            ->assertJsonPath('data.items.0.serviceId', Ids::PULIDO)
            ->assertJsonPath('data.items.1.description', 'Reparación de cofre');

        $this->getJson('/api/v1/quotes/'.Ids::QUOTE)
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.workOrder', ['id' => $response->json('data.id'), 'number' => 'ORD-2026-0001']);
    });

    it('solo una vez, solo aceptadas y sin cambiar el descuento', function () {
        $this->putJson('/api/v1/quotes/'.Ids::QUOTE, ['vehicleId' => Ids::VERSA])->assertCreated();

        convertQuote()->assertConflict()->assertJsonPath('code', 'QUOTE_NOT_ACCEPTED')
            ->assertJsonPath('detail', 'Solo se convierte en orden una cotización aceptada; su estado es «Borrador».');

        convertQuote(quote: Ids::MISSING)->assertNotFound()->assertJsonPath('code', 'QUOTE_NOT_FOUND');
        convertQuote(['discount' => '0'])->assertUnprocessable()->assertJsonPath('errors.discount', ['Este campo no existe en este endpoint.']);
    });

    it('una cotización se convierte en una sola orden', function () {
        acceptedQuoteViaApi();
        convertQuote()->assertCreated();

        convertQuote(key: 2)
            ->assertConflict()
            ->assertJsonPath('code', 'QUOTE_ALREADY_CONVERTED')
            ->assertJsonPath('detail', 'Esta cotización ya se convirtió en la orden ORD-2026-0001.');

        $this->assertDatabaseCount('work_orders', 1);
    });
});

describe('cambios y etapas', function () {
    beforeEach(function () {
        $this->order = openOrder(['mileage' => 50000, 'items' => [['description' => 'Pintura de cofre', 'unitPrice' => '3500']]])->json('data.id');
    });

    it('PATCH cambia anotaciones y partidas sobre la versión vista', function () {
        patchOrder($this->order, ['notes' => 'Revisar luces', 'discount' => '500'], version: null)->assertStatus(428);
        patchOrder($this->order, ['notes' => 'Revisar luces'], version: 9)->assertStatus(412);

        patchOrder($this->order, [
            'notes' => 'Revisar luces',
            'mileage' => null,
            'items' => [['description' => 'Pintura de cofre', 'unitPrice' => '3500'], ['description' => 'Faro', 'unitPrice' => '900']],
        ], version: 1)
            ->assertOk()
            ->assertHeader('ETag', '"v2"')
            ->assertJsonPath('data.notes', 'Revisar luces')
            ->assertJsonPath('data.mileage', null)
            ->assertJsonPath('data.total', '4400.00');

        $this->putJson("/api/v1/work-orders/{$this->order}/items", ['items' => []], ['If-Match' => '"v2"'])
            ->assertOk()
            ->assertJsonPath('data.total', '0.00')
            ->assertJsonPath('data.version', 3);
    });

    it('avanza de etapa, queda en espera y lo guarda en el historial', function () {
        moveOrder($this->order, ['status' => 'paint', 'holdReason' => 'parts', 'note' => 'Esperando la defensa', 'visibleToCustomer' => true], 1)
            ->assertOk()
            ->assertHeader('ETag', '"v2"')
            ->assertJsonPath('data.status', 'paint')
            ->assertJsonPath('data.holdReason', 'parts');

        $this->travel(2)->hours();
        moveOrder($this->order, ['status' => 'paint'], 2)->assertOk()->assertJsonPath('data.holdReason', null);

        $this->getJson("/api/v1/work-orders/{$this->order}/status-changes")
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.holdReason', null)
            ->assertJsonPath('data.0.changedAt', '2026-12-05T18:30:00+00:00')
            ->assertJsonPath('data.1', [
                'fromStatus' => 'received',
                'toStatus' => 'paint',
                'holdReason' => 'parts',
                'note' => 'Esperando la defensa',
                'visibleToCustomer' => true,
                'changedAt' => '2026-12-05T16:30:00+00:00',
            ]);

        $this->getJson("/api/v1/work-orders/{$this->order}/status-changes?sort=changedAt&perPage=1")
            ->assertJsonPath('data.0.toStatus', 'received')
            ->assertJsonPath('meta.lastPage', 3);
    });

    it('regresar pide motivo; entregar cierra la orden', function () {
        moveOrder($this->order, ['status' => 'ready'], 1)->assertOk();

        moveOrder($this->order, ['status' => 'paint'], 2)
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['note' => ['Regresar a «Pintura» es retrabajo: escribe el motivo.']]);

        moveOrder($this->order, ['status' => 'delivered'], 2)
            ->assertOk()
            ->assertJsonPath('data.deliveredAt', '2026-12-05T16:30:00+00:00');

        patchOrder($this->order, ['notes' => 'Otra'], 3)->assertConflict()->assertJsonPath('code', 'WORK_ORDER_CLOSED');
        moveOrder($this->order, ['status' => 'ready', 'note' => 'Regresó'], 3)
            ->assertConflict()
            ->assertJsonPath('detail', 'La orden ya está entregada; no se puede cambiar.');

        expect(WorkOrderStatusChangeRecord::query()->pluck('to_status')->all())->toBe(['received', 'ready', 'delivered']);
    });

    it('valida el cuerpo del cambio de etapa', function () {
        moveOrder($this->order, ['status' => 'paint', 'visibleToCustomer' => 'sí', 'by' => 'Juan'], 1)
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'visibleToCustomer' => ['Debe ser true o false.'],
                'by' => ['Este campo no existe en este endpoint.'],
            ]);

        $this->postJson("/api/v1/work-orders/{$this->order}/status-changes", ['status' => 'paint'])->assertStatus(428);
    });
});

describe('GET /work-orders', function () {
    beforeEach(function () {
        $this->versa = openOrder(['promisedOn' => '2026-12-04'])->json('data.id');
        $this->travel(1)->minutes();
        $this->jetta = openOrder(['vehicleId' => Ids::JETTA, 'promisedOn' => '2026-12-20'], key: 2)->json('data.id');
        $this->travel(1)->minutes();
        $this->delivered = openOrder(['promisedOn' => '2026-12-01'], key: 3)->json('data.id');
        moveOrder($this->delivered, ['status' => 'delivered'], 1)->assertOk();
    });

    it('lista sin partidas, de la más reciente a la más vieja', function () {
        $this->getJson('/api/v1/work-orders')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.1.id', $this->jetta)
            ->assertJsonMissingPath('data.0.items');
    });

    it('filtra por abiertas, etapa, cliente, vencidas y busca por placas', function () {
        $ids = fn (string $query): array => array_column($this->getJson("/api/v1/work-orders?{$query}")->assertOk()->json('data'), 'id');

        expect($ids('filter[status]=open'))->toBe([$this->jetta, $this->versa])
            ->and($ids('filter[status]=delivered'))->toBe([$this->delivered])
            ->and($ids('filter[customerId]='.Ids::ANA))->toBe([$this->jetta])
            // Vencida: entrega estimada antes de hoy y sigue en el taller.
            ->and($ids('filter[overdue]=true'))->toBe([$this->versa])
            ->and($ids('q=abc-12'))->toBe([$this->jetta])
            ->and($ids('sort=promisedOn'))->toBe([$this->delivered, $this->versa, $this->jetta]);
    });

    it('deja al final las órdenes sin entrega estimada, en los dos sentidos', function () {
        $undated = openOrder(key: 4)->json('data.id');
        $ids = fn (string $sort): array => array_column($this->getJson("/api/v1/work-orders?sort={$sort}")->assertOk()->json('data'), 'id');

        expect($ids('promisedOn'))->toBe([$this->delivered, $this->versa, $this->jetta, $undated])
            ->and($ids('-promisedOn'))->toBe([$this->jetta, $this->versa, $this->delivered, $undated]);
    });

    it('rechaza filtros que no existen o mal formados', function () {
        $this->getJson('/api/v1/work-orders?filter[status]=pintura')->assertBadRequest()->assertJsonPath('code', 'INVALID_PARAMETER');
        $this->getJson('/api/v1/work-orders?filter[overdue]=1')->assertBadRequest();
        $this->getJson('/api/v1/work-orders?filter[location]=shop')->assertBadRequest();
        $this->getJson('/api/v1/work-orders/'.Ids::MISSING)->assertNotFound()->assertJsonPath('code', 'WORK_ORDER_NOT_FOUND');
        $this->getJson('/api/v1/work-orders/'.Ids::MISSING.'/status-changes')->assertNotFound();
    });
});
