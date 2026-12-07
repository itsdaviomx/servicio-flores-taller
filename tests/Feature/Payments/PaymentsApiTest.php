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

    CustomerRecord::factory()->create(['id' => Ids::JUAN, 'name' => 'Juan Pérez', 'tax_id' => 'PEJJ800101AB1']);
    CustomerRecord::factory()->create(['id' => Ids::ANA, 'name' => 'Ana López', 'tax_id' => null]);
    VehicleRecord::factory()->create([
        'id' => Ids::VERSA, 'customer_id' => Ids::JUAN, 'make' => 'Nissan', 'model' => 'Versa', 'year' => 2019, 'plate' => 'TNM1234',
    ]);
    VehicleRecord::factory()->create([
        'id' => Ids::JETTA, 'customer_id' => Ids::ANA, 'make' => 'Volkswagen', 'model' => 'Jetta', 'year' => 2022, 'plate' => 'ABC1234',
    ]);
});

/** Una clave de idempotencia distinta por número. */
function paymentKey(int $n = 1): string
{
    return sprintf('0193a6f3-0000-7000-8000-%012d', $n);
}

/** Orden recibida con una partida de ese precio; devuelve su id. */
function payableOrder(string $price = '3500.00', string $vehicle = Ids::VERSA, int $key = 900): string
{
    return test()->postJson('/api/v1/work-orders', [
        'vehicleId' => $vehicle,
        'items' => [['description' => 'Reparación de cofre', 'unitPrice' => $price]],
    ], ['Idempotency-Key' => paymentKey($key)])->assertCreated()->json('data.id');
}

/** @param  array<string, mixed>  $body */
function payOrder(string $order, array $body = [], int $key = 1): TestResponse
{
    return test()->postJson("/api/v1/work-orders/{$order}/payments", ['amount' => '1500.00', 'method' => 'cash', ...$body], [
        'Idempotency-Key' => paymentKey($key),
    ]);
}

/** @param  array<string, mixed>  $changes */
function patchPaymentVia(string $id, array $changes, ?int $version): TestResponse
{
    return test()->json('PATCH', "/api/v1/payments/{$id}", $changes, [
        'CONTENT_TYPE' => 'application/merge-patch+json',
        ...($version === null ? [] : ['If-Match' => "\"v{$version}\""]),
    ]);
}

function cancelPaymentVia(string $id, ?string $reason, int $version): TestResponse
{
    return test()->postJson("/api/v1/payments/{$id}/cancellation", ['reason' => $reason], ['If-Match' => "\"v{$version}\""]);
}

function moveOrderTo(string $order, string $status, int $version): void
{
    test()->postJson("/api/v1/work-orders/{$order}/status-changes", ['status' => $status, 'note' => 'Prueba'], ['If-Match' => "\"v{$version}\""])
        ->assertOk();
}

describe('POST /work-orders/{id}/payments', function () {
    it('registra el anticipo de hoy y responde cómo queda la cuenta', function () {
        $order = payableOrder();
        $response = payOrder($order, ['isDeposit' => true, 'notes' => 'Para refacciones'])
            ->assertCreated()
            ->assertHeader('ETag', '"v1"');

        $id = $response->json('data.id');

        $response->assertHeader('Location', "http://localhost/api/v1/payments/{$id}")
            ->assertExactJson(['data' => [
                'id' => $id,
                'workOrder' => ['id' => $order, 'number' => 'ORD-2026-0001', 'total' => '3500.00', 'paid' => '1500.00', 'balance' => '2000.00'],
                'amount' => '1500.00',
                'paidOn' => '2026-12-05',
                'method' => 'cash',
                'isDeposit' => true,
                'invoiced' => false,
                'invoiceNumber' => null,
                'notes' => 'Para refacciones',
                'cancelledAt' => null,
                'cancellationReason' => null,
                'version' => 1,
                'createdAt' => '2026-12-05T16:30:00+00:00',
                'updatedAt' => '2026-12-05T16:30:00+00:00',
            ]]);
    });

    it('"hoy" es el día del taller, no el de UTC', function () {
        $order = payableOrder();
        // 21:00 del 5 en el taller; ya es 6 en UTC.
        $this->travelTo('2026-12-06 03:00:00');

        payOrder($order)->assertCreated()->assertJsonPath('data.paidOn', '2026-12-05');
        payOrder($order, ['paidOn' => '2026-12-06'], key: 2)
            ->assertUnprocessable()
            ->assertJsonPath('errors.paidOn', ['La fecha del pago no puede ser futura.']);
    });

    it('exige Idempotency-Key y, repetida, no cobra dos veces', function () {
        $order = payableOrder();

        $this->postJson("/api/v1/work-orders/{$order}/payments", ['amount' => '100', 'method' => 'cash'])
            ->assertBadRequest()
            ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');

        $first = payOrder($order)->assertCreated();

        payOrder($order)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.id', $first->json('data.id'));

        payOrder($order, ['amount' => '1000.00'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REUSED');

        payOrder($order, key: 2)->assertCreated()->assertJsonPath('data.workOrder.balance', '500.00');

        $this->assertDatabaseCount('payments', 2);
    });

    it('revierte el pago si no se puede guardar la respuesta y permite reintentar', function () {
        $order = payableOrder();
        $fail = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$fail): void {
            if ($fail && str_starts_with($query, 'update') && str_contains($query, 'idempotency_keys')) {
                throw new RuntimeException('Falló el guardado de la respuesta de prueba.');
            }
        });

        payOrder($order)->assertInternalServerError();
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseMissing('audit_logs', ['entity' => 'payment']);
        $this->assertDatabaseMissing('idempotency_keys', ['idempotency_key' => paymentKey()]);

        $fail = false;
        payOrder($order)->assertCreated()->assertJsonPath('data.workOrder.balance', '2000.00');
        $this->assertDatabaseCount('payments', 1);
    });

    it('valida tipos y campos', function () {
        payOrder(payableOrder(), ['amount' => 1500, 'isDeposit' => 'sí', 'workOrderId' => Ids::ORDER])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'amount' => ['Envía el importe como texto, por ejemplo "1500.00".'],
                'isDeposit' => ['Debe ser true o false.'],
                'workOrderId' => ['Este campo no existe en este endpoint.'],
            ]);
    });

    it('reporta todas las reglas juntas', function () {
        $order = payableOrder();
        payOrder($order, ['amount' => '0', 'method' => 'cheque', 'paidOn' => '2026-12-31', 'invoiceNumber' => 'A-1'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonPath('errors', [
                'amount' => ['El monto debe ser mayor que 0.'],
                'paidOn' => ['La fecha del pago no puede ser futura.'],
                'method' => ['Usa cash, transfer o card.'],
                'invoiceNumber' => ['Un pago sin facturar no lleva folio de factura: márcalo como facturado o quita el folio.'],
            ]);

        $this->assertDatabaseCount('payments', 0);

        // La reserva fallida no impide corregir el cuerpo con la misma clave.
        payOrder($order)->assertCreated()->assertJsonPath('data.workOrder.balance', '2000.00');
    });

    it('la orden debe existir y no estar cancelada; entregada sí recibe pagos', function () {
        payOrder(Ids::MISSING)->assertNotFound()->assertJsonPath('code', 'WORK_ORDER_NOT_FOUND');

        $cancelled = payableOrder();
        moveOrderTo($cancelled, 'cancelled', 1);

        payOrder($cancelled)
            ->assertConflict()
            ->assertJsonPath('code', 'WORK_ORDER_CANCELLED')
            ->assertJsonPath('detail', 'La orden ORD-2026-0001 está cancelada; no recibe pagos.');

        $delivered = payableOrder(key: 901);
        moveOrderTo($delivered, 'delivered', 1);

        payOrder($delivered, key: 2)->assertCreated();
    });

    it('se puede pagar de más: el saldo queda negativo', function () {
        payOrder(payableOrder('1000.00'), ['amount' => '1200.00'])
            ->assertCreated()
            ->assertJsonPath('data.workOrder.balance', '-200.00');
    });
});

describe('GET /work-orders/{id}/payments y /payments/{id}', function () {
    it('lista los pagos de la orden por fecha, cancelados incluidos', function () {
        $order = payableOrder();
        $late = payOrder($order, ['paidOn' => '2026-12-04', 'amount' => '500'], key: 1)->json('data.id');
        $first = payOrder($order, ['paidOn' => '2026-12-01', 'isDeposit' => true], key: 2)->json('data.id');
        cancelPaymentVia($late, 'Se capturó dos veces', 1)->assertOk();

        $this->getJson("/api/v1/work-orders/{$order}/payments")
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $first)
            ->assertJsonPath('data.1.id', $late)
            ->assertJsonPath('data.1.cancellationReason', 'Se capturó dos veces')
            // La cuenta de la orden ya no cuenta el cancelado.
            ->assertJsonPath('data.0.workOrder.paid', '1500.00');

        $this->getJson("/api/v1/work-orders/{$order}/payments?sort=-paidOn")->assertJsonPath('data.0.id', $late);
        $this->getJson("/api/v1/work-orders/{$order}/payments?sort=amount")->assertBadRequest()->assertJsonPath('code', 'INVALID_PARAMETER');
        $this->getJson('/api/v1/work-orders/'.Ids::MISSING.'/payments')->assertNotFound()->assertJsonPath('code', 'WORK_ORDER_NOT_FOUND');
    });

    it('muestra un pago con su ETag', function () {
        $id = payOrder(payableOrder())->json('data.id');

        $this->getJson("/api/v1/payments/{$id}")->assertOk()->assertHeader('ETag', '"v1"')->assertJsonPath('data.amount', '1500.00');
        $this->getJson('/api/v1/payments/'.Ids::MISSING)->assertNotFound()->assertJsonPath('code', 'PAYMENT_NOT_FOUND');
        $this->getJson('/api/v1/payments/no-es-uuid')->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
    });
});

describe('PATCH /payments/{id}', function () {
    it('marca el pago como facturado', function () {
        $id = payOrder(payableOrder())->json('data.id');

        patchPaymentVia($id, ['invoiced' => true, 'invoiceNumber' => 'F-1024', 'method' => 'transfer'], 1)
            ->assertOk()
            ->assertHeader('ETag', '"v2"')
            ->assertJsonPath('data.invoiced', true)
            ->assertJsonPath('data.invoiceNumber', 'F-1024')
            ->assertJsonPath('data.method', 'transfer')
            ->assertJsonPath('data.amount', '1500.00');
    });

    it('el monto no se cambia', function () {
        $id = payOrder(payableOrder())->json('data.id');

        patchPaymentVia($id, ['amount' => '1200.00'], 1)
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['amount' => ['El monto no se cambia: cancela este pago y registra uno nuevo.']]);
    });

    it('exige la versión que se editó', function () {
        $id = payOrder(payableOrder())->json('data.id');

        patchPaymentVia($id, ['notes' => 'x'], null)->assertStatus(428);
        patchPaymentVia($id, ['notes' => 'x'], 1)->assertOk();
        patchPaymentVia($id, ['notes' => 'y'], 1)
            ->assertStatus(412)
            ->assertJsonPath('detail', 'El pago cambió mientras lo editabas (tenías la versión 1; ahora es la 2). Vuelve a cargar la versión actual.');
    });
});

describe('POST /payments/{id}/cancellation', function () {
    it('cancela con motivo y el saldo vuelve a subir', function () {
        $id = payOrder(payableOrder())->json('data.id');

        cancelPaymentVia($id, null, 1)
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['reason' => ['Escribe por qué se cancela el pago.']]);

        cancelPaymentVia($id, 'El cliente pidió la devolución', 1)
            ->assertOk()
            ->assertHeader('ETag', '"v2"')
            ->assertJsonPath('data.cancelledAt', '2026-12-05T16:30:00+00:00')
            ->assertJsonPath('data.cancellationReason', 'El cliente pidió la devolución')
            ->assertJsonPath('data.workOrder.paid', '0.00')
            ->assertJsonPath('data.workOrder.balance', '3500.00');

        cancelPaymentVia($id, 'Otra vez', 2)->assertConflict()->assertJsonPath('code', 'PAYMENT_CANCELLED');
        patchPaymentVia($id, ['notes' => 'x'], 2)->assertConflict()->assertJsonPath('code', 'PAYMENT_CANCELLED');
    });
});

describe('saldo en las órdenes', function () {
    it('cada orden muestra lo pagado y lo que falta; filter[owing] deja las que deben', function () {
        $paid = payableOrder('1000.00');
        $owing = payableOrder('3500.00', Ids::JETTA, key: 901);
        $cancelled = payableOrder('800.00', key: 902);
        payOrder($paid, ['amount' => '1000.00'], key: 1);
        payOrder($owing, ['amount' => '500.00'], key: 2);
        moveOrderTo($cancelled, 'cancelled', 1);

        $this->getJson("/api/v1/work-orders/{$owing}")
            ->assertJsonPath('data.paid', '500.00')
            ->assertJsonPath('data.balance', '3000.00');

        $this->getJson('/api/v1/work-orders?filter[owing]=true')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $owing);

        $this->getJson('/api/v1/work-orders?filter[owing]=false')->assertBadRequest()->assertJsonPath('code', 'INVALID_PARAMETER');
    });
});

describe('GET /reports/payments', function () {
    beforeEach(function () {
        $this->versa = payableOrder('5000.00');
        $jetta = payableOrder('2000.00', Ids::JETTA, key: 901);
        payOrder($this->versa, ['amount' => '999.00', 'paidOn' => '2026-11-30'], key: 1);
        payOrder($this->versa, ['amount' => '1000.00', 'paidOn' => '2026-12-01', 'isDeposit' => true], key: 2);
        payOrder($jetta, ['amount' => '2000.00', 'paidOn' => '2026-12-03', 'method' => 'transfer', 'invoiced' => true, 'invoiceNumber' => 'F-77'], key: 3);
        $cancelled = payOrder($jetta, ['amount' => '300.00', 'paidOn' => '2026-12-02'], key: 4)->json('data.id');
        cancelPaymentVia($cancelled, 'Duplicado', 1)->assertOk();
    });

    it('da los pagos vigentes del mes con base e IVA, en JSON', function () {
        $response = $this->getJson('/api/v1/reports/payments?month=2026-12');

        $response->assertOk()
            ->assertHeader('Vary', 'Accept')
            ->assertJsonPath('data.month', '2026-12')
            ->assertJsonPath('data.taxRate', '0.16')
            ->assertJsonPath('data.count', 2)
            ->assertJsonPath('data.total', '3000.00')
            ->assertJsonPath('data.base', '2586.21')
            ->assertJsonPath('data.tax', '413.79')
            ->assertJsonPath('data.payments.0', [
                'id' => $response->json('data.payments.0.id'),
                'paidOn' => '2026-12-01',
                'workOrderId' => $this->versa,
                'workOrderNumber' => 'ORD-2026-0001',
                'customerName' => 'Juan Pérez',
                'customerTaxId' => 'PEJJ800101AB1',
                'vehicle' => ['make' => 'Nissan', 'model' => 'Versa', 'year' => 2019, 'plate' => 'TNM1234'],
                'method' => 'cash',
                'isDeposit' => true,
                'invoiced' => false,
                'invoiceNumber' => null,
                'amount' => '1000.00',
                'base' => '862.07',
                'tax' => '137.93',
            ])
            ->assertJsonPath('data.payments.1.invoiceNumber', 'F-77');
    });

    it('sin mes, es el mes en curso del taller', function () {
        $this->getJson('/api/v1/reports/payments')->assertOk()->assertJsonPath('data.month', '2026-12');
        $this->getJson('/api/v1/reports/payments?month=2026-11')->assertJsonPath('data.total', '999.00');
    });

    it('da el CSV para la contadora', function () {
        $response = $this->get('/api/v1/reports/payments?month=2026-12', ['Accept' => 'text/csv'])
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="pagos-2026-12.csv"');

        expect($response->getContent())->toBe(
            "\u{FEFF}Fecha,Folio,Cliente,RFC,Vehículo,\"Forma de pago\",Anticipo,Facturado,\"Folio de factura\",Monto,Base,IVA\r\n"
            ."2026-12-01,ORD-2026-0001,\"Juan Pérez\",PEJJ800101AB1,\"Nissan Versa 2019 · TNM1234\",Efectivo,Sí,No,,1000.00,862.07,137.93\r\n"
            ."2026-12-03,ORD-2026-0002,\"Ana López\",,\"Volkswagen Jetta 2022 · ABC1234\",Transferencia,No,Sí,F-77,2000.00,1724.14,275.86\r\n",
        );
    });

    it('un texto que parece fórmula no se ejecuta al abrir el CSV', function () {
        CustomerRecord::query()->whereKey(Ids::JUAN)->update(['name' => '=HYPERLINK("http://x","Juan")']);

        expect($this->get('/api/v1/reports/payments?month=2026-12', ['Accept' => 'text/csv'])->getContent())
            ->toContain('"\'=HYPERLINK(""http://x"",""Juan"")"');
    });

    it('valida el mes, los parámetros y el formato pedido', function () {
        $this->getJson('/api/v1/reports/payments?month=2026-13')
            ->assertBadRequest()
            ->assertJsonPath('errors', ['month' => ['Usa el mes como AAAA-MM, por ejemplo 2026-12.']]);
        $this->getJson('/api/v1/reports/payments?page=2')->assertBadRequest()->assertJsonPath('code', 'INVALID_PARAMETER');
        $this->call('GET', '/api/v1/reports/payments', server: ['HTTP_ACCEPT' => ''])->assertOk()->assertJsonPath('data.month', '2026-12');
        $this->get('/api/v1/reports/payments', ['Accept' => '*/*'])->assertOk()->assertJsonPath('data.month', '2026-12');
        $this->get('/api/v1/reports/payments', ['Accept' => 'text/html'])
            ->assertStatus(406)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('code', 'NOT_ACCEPTABLE');
    });
});
