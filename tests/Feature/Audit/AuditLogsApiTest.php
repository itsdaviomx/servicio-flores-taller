<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\Ids;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;
use Workshop\Shared\Application\AuditEntry;
use Workshop\Shared\Application\AuditTrail;

beforeEach(function () {
    $this->staff = User::factory()->create(['name' => 'Rosa Díaz']);
    $this->actingAs($this->staff, 'web');
    // 10:30 en el taller (UTC−6).
    $this->travelTo('2026-12-05 16:30:00');

    CustomerRecord::factory()->create(['id' => Ids::JUAN, 'name' => 'Juan Pérez']);
    VehicleRecord::factory()->create([
        'id' => Ids::VERSA, 'customer_id' => Ids::JUAN, 'make' => 'Nissan', 'model' => 'Versa', 'year' => 2019, 'plate' => 'TNM1234',
    ]);
});

function auditKey(int $n): string
{
    return sprintf('0193a6f9-0000-7000-8000-%012d', $n);
}

/** Orden con una partida de $3,500; devuelve su id. */
function auditedOrder(int $key = 900): string
{
    return test()->postJson('/api/v1/work-orders', [
        'vehicleId' => Ids::VERSA,
        'items' => [['description' => 'Reparación de cofre', 'unitPrice' => '3500']],
    ], ['Idempotency-Key' => auditKey($key)])->assertCreated()->json('data.id');
}

function auditedPayment(string $order, int $key = 1): TestResponse
{
    return test()->postJson("/api/v1/work-orders/{$order}/payments", ['amount' => '1500.00', 'method' => 'cash'], [
        'Idempotency-Key' => auditKey($key),
    ])->assertCreated();
}

/** @param  array<string, string>  $query */
function auditLogs(array $query = []): TestResponse
{
    return test()->getJson('/api/v1/audit-logs'.($query === [] ? '' : '?'.http_build_query($query)));
}

describe('GET /audit-logs', function () {
    it('pide sesión', function () {
        auth('web')->logout();
        auth()->forgetGuards();

        auditLogs()->assertUnauthorized();
    });

    it('dice quién, cuándo y con qué petición; el más nuevo primero', function () {
        $order = auditedOrder();
        $payment = auditedPayment($order);
        $paymentId = $payment->json('data.id');

        auditLogs(['filter' => ['workOrderId' => $order]])
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.1.entity', 'work_order')
            ->assertJsonPath('data.1.action', 'created')
            ->assertJsonPath('data.0', [
                'id' => 2,
                'entity' => 'payment',
                'entityId' => $paymentId,
                'action' => 'created',
                'subject' => '$1,500.00',
                'actor' => ['type' => 'user', 'name' => 'Rosa Díaz'],
                'workOrder' => ['id' => $order, 'number' => 'ORD-2026-0001'],
                'quote' => null,
                'changes' => [
                    ['field' => 'amount', 'from' => null, 'to' => '1500.00'],
                    ['field' => 'paidOn', 'from' => null, 'to' => '2026-12-05'],
                    ['field' => 'method', 'from' => null, 'to' => 'cash'],
                    ['field' => 'isDeposit', 'from' => null, 'to' => 'false'],
                    ['field' => 'invoiced', 'from' => null, 'to' => 'false'],
                ],
                'correlationId' => $payment->headers->get('X-Correlation-Id'),
                'createdAt' => '2026-12-05T16:30:00+00:00',
            ]);
    });

    it('anota como "portal" lo que el cliente decide desde su link', function () {
        test()->putJson('/api/v1/quotes/'.Ids::QUOTE, [
            'vehicleId' => Ids::VERSA,
            'items' => [['description' => 'Reparación de cofre', 'unitPrice' => '3500']],
        ])->assertCreated();
        $url = test()->postJson('/api/v1/quotes/'.Ids::QUOTE.'/links', [])->assertCreated()->json('data.url');

        auth('web')->logout();
        auth()->forgetGuards();
        $this->withHeader('Referer', 'http://localhost/portal');
        test()->postJson('/api/v1/portal/session', ['token' => parse_url($url, PHP_URL_FRAGMENT)])->assertNoContent();
        test()->postJson('/api/v1/portal/quote/decisions', ['decision' => 'accepted'], [
            'If-Match' => '"v2"',
            'Idempotency-Key' => auditKey(50),
        ])->assertOk();

        $this->actingAs($this->staff, 'web');
        $entries = auditLogs(['filter' => ['quoteId' => Ids::QUOTE], 'sort' => 'createdAt'])->assertOk()->json('data');

        expect(array_map(fn (array $entry): array => [$entry['entity'], $entry['action'], $entry['actor']['type'], $entry['actor']['name']], $entries))
            ->toBe([
                ['quote', 'created', 'user', 'Rosa Díaz'],
                ['portal_link', 'created', 'user', 'Rosa Díaz'],
                ['quote', 'accepted', 'portal', null],
            ])
            ->and($entries[2]['quote'])->toBe(['id' => Ids::QUOTE, 'number' => 'COT-2026-0001'])
            ->and($entries[2]['changes'])->toBe([
                ['field' => 'channel', 'from' => null, 'to' => 'portal'],
                ['field' => 'total', 'from' => null, 'to' => '3500.00'],
            ]);
    });

    it('guarda el nombre de lo que se borra', function () {
        $this->deleteJson('/api/v1/vehicles/'.Ids::VERSA)->assertNoContent();
        $this->deleteJson('/api/v1/customers/'.Ids::JUAN)->assertNoContent();

        $entries = auditLogs(['filter' => ['entity' => 'customer,vehicle']])->assertOk()->json('data');

        expect(array_map(fn (array $entry): array => [$entry['entity'], $entry['action'], $entry['subject']], $entries))->toBe([
            ['customer', 'deleted', 'Juan Pérez'],
            ['vehicle', 'deleted', 'Nissan Versa 2019 · TNM1234'],
        ]);
    });

    it('filtra por tipo y por días del taller, no de UTC', function () {
        // 23:30 del 4 en el taller.
        $this->travelTo('2026-12-05 05:30:00');
        $order = auditedOrder();
        $this->travelTo('2026-12-05 16:30:00');
        $payment = auditedPayment($order, 1)->json('data.id');
        // 00:30 del 6 en el taller.
        $this->travelTo('2026-12-06 06:30:00');
        auditedPayment($order, 2);

        $ids = fn (array $query): array => array_column(auditLogs(['filter' => $query])->assertOk()->json('data'), 'entityId');

        expect($ids(['from' => '2026-12-05', 'to' => '2026-12-05']))->toBe([$payment])
            ->and($ids(['to' => '2026-12-04']))->toBe([$order])
            ->and($ids(['entity' => 'payment', 'from' => '2026-12-05']))->toHaveCount(2)
            ->and($ids(['entity' => 'work_order']))->toBe([$order]);
    });

    it('rechaza filtros que no existen o mal escritos', function (array $query, string $parameter) {
        $response = auditLogs($query)->assertBadRequest()->assertJsonPath('code', 'INVALID_PARAMETER');

        expect(array_keys($response->json('errors')))->toBe([$parameter]);
    })->with([
        'tipo desconocido' => [['filter' => ['entity' => 'pago']], 'filter[entity]'],
        'fecha inválida' => [['filter' => ['from' => '2026-13-01']], 'filter[from]'],
        'rango al revés' => [['filter' => ['from' => '2026-12-06', 'to' => '2026-12-05']], 'filter[to]'],
        'id que no es UUID' => [['filter' => ['workOrderId' => '123']], 'filter[workOrderId]'],
        'filtro no permitido' => [['filter' => ['action' => 'created']], 'filter[action]'],
        'búsqueda' => [['q' => 'pago'], 'q'],
    ]);
});

describe('atomicidad', function () {
    it('si la bitácora falla, el cambio tampoco se guarda', function () {
        $order = auditedOrder();
        $this->app->instance(AuditTrail::class, new class implements AuditTrail
        {
            public function record(AuditEntry $entry): void
            {
                throw new RuntimeException('La bitácora no está disponible.');
            }
        });

        $this->postJson("/api/v1/work-orders/{$order}/payments", ['amount' => '1500.00', 'method' => 'cash'], [
            'Idempotency-Key' => auditKey(1),
        ])->assertServerError();

        expect(DB::table('payments')->count())->toBe(0)
            ->and(DB::table('audit_logs')->count())->toBe(1);
    });
});
