<?php

declare(strict_types=1);

use App\Models\User;
use Tests\Support\Ids;
use Workshop\Collaborators\Infrastructure\Persistence\CollaboratorRecord;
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
    CollaboratorRecord::factory()->create([
        'id' => Ids::PAINTER, 'contact_name' => 'Pedro Ramírez', 'workshop_name' => 'Pinturas Ramírez',
        'specialty' => 'paint', 'phone' => '5551230101', 'whatsapp' => null,
    ]);
});

function dashboardKey(int $n): string
{
    return sprintf('0193a6f5-0000-7000-8000-%012d', $n);
}

/** Orden recibida hoy; con una partida de ese precio, o sin partidas (total 0). */
function dashboardOrder(int $key, ?string $price = null, ?string $promisedOn = null): string
{
    return test()->postJson('/api/v1/work-orders', [
        'vehicleId' => Ids::VERSA,
        'promisedOn' => $promisedOn,
        'items' => $price === null ? [] : [['description' => 'Reparación', 'unitPrice' => $price]],
    ], ['Idempotency-Key' => dashboardKey($key)])->assertCreated()->json('data.id');
}

/** @param  array<string, mixed>  $change */
function dashboardMove(string $order, array $change, int $version): void
{
    test()->postJson("/api/v1/work-orders/{$order}/status-changes", $change, ['If-Match' => "\"v{$version}\""])->assertOk();
}

function dashboardPay(string $order, string $amount, int $key): void
{
    test()->postJson("/api/v1/work-orders/{$order}/payments", ['amount' => $amount, 'method' => 'cash'], [
        'Idempotency-Key' => dashboardKey($key),
    ])->assertCreated();
}

/** @param  array<string, mixed>  $body */
function dashboardAssign(string $order, array $body, int $key): void
{
    test()->postJson("/api/v1/work-orders/{$order}/assignments", [
        'collaboratorId' => Ids::PAINTER,
        'scope' => 'Pintar cofre',
        ...$body,
    ], ['Idempotency-Key' => dashboardKey($key)])->assertCreated();
}

describe('GET /dashboard', function () {
    it('con el taller vacío responde todo en cero, con todas las etapas abiertas', function () {
        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertExactJson(['data' => [
                'date' => '2026-12-05',
                'inShop' => 0,
                'byStatus' => ['received' => 0, 'bodywork' => 0, 'prep' => 0, 'paint' => 0, 'finishing' => 0, 'ready' => 0],
                'onHold' => 0,
                'overdue' => 0,
                'dueToday' => 0,
                'atCollaborators' => ['vehicles' => 0, 'late' => 0],
                'receivable' => ['amount' => '0.00', 'orders' => 0],
                'deliveredOwing' => ['amount' => '0.00', 'orders' => 0],
            ]]);
    });

    it('cuenta carros por etapa, atrasos, carros fuera y saldos pendientes', function () {
        // Recibida, prometida ayer: atrasada. Dejó anticipo.
        $late = dashboardOrder(1, '3000.50', '2026-12-04');
        dashboardPay($late, '1000.25', 101);

        // En pintura y en espera de refacciones, prometida hoy; el carro está con el pintor y ya debía regresar.
        $paint = dashboardOrder(2, '4500.10', '2026-12-05');
        dashboardMove($paint, ['status' => 'paint', 'holdReason' => 'parts', 'note' => 'Falta la defensa'], 1);
        dashboardAssign($paint, ['vehicleLocation' => 'collaborator', 'sentOn' => '2026-12-01', 'expectedBackOn' => '2026-12-04'], 201);

        // Lista y pagada: no debe nada.
        $ready = dashboardOrder(3, '1200.00', '2026-12-10');
        dashboardMove($ready, ['status' => 'ready'], 1);
        dashboardPay($ready, '1200.00', 102);

        // En hojalatería con un maestro que viene al taller (atrasado, pero el carro no salió) y sin partidas aún.
        $bodywork = dashboardOrder(4);
        dashboardMove($bodywork, ['status' => 'bodywork'], 1);
        dashboardAssign($bodywork, ['vehicleLocation' => 'shop', 'sentOn' => '2026-12-01', 'expectedBackOn' => '2026-12-02'], 202);

        // Entregada con saldo: ya no cuenta como atrasada aunque se prometió antes.
        $owing = dashboardOrder(5, '2500.00', '2026-12-01');
        dashboardPay($owing, '1000.00', 103);
        dashboardMove($owing, ['status' => 'delivered'], 1);

        // Entregada y pagada de más: no descuenta lo que deben las demás.
        $overpaid = dashboardOrder(6, '800.00');
        dashboardPay($overpaid, '1000.00', 104);
        dashboardMove($overpaid, ['status' => 'delivered'], 1);

        // Cancelada: ni está en el taller ni se le cobra.
        $cancelled = dashboardOrder(7, '5000.00', '2026-12-03');
        dashboardMove($cancelled, ['status' => 'cancelled', 'note' => 'El cliente se llevó el carro'], 1);

        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertExactJson(['data' => [
                'date' => '2026-12-05',
                'inShop' => 4,
                'byStatus' => ['received' => 1, 'bodywork' => 1, 'prep' => 0, 'paint' => 1, 'finishing' => 0, 'ready' => 1],
                'onHold' => 1,
                'overdue' => 1,
                'dueToday' => 1,
                'atCollaborators' => ['vehicles' => 1, 'late' => 1],
                // 2000.25 + 4500.10 + 1500.00
                'receivable' => ['amount' => '8000.35', 'orders' => 3],
                'deliveredOwing' => ['amount' => '1500.00', 'orders' => 1],
            ]]);
    });

    it('usa el día del taller, no el de UTC', function () {
        dashboardOrder(1, promisedOn: '2026-12-05');

        // 23:30 del 5 en el taller ya es el 6 en UTC: la orden vence hoy, no está atrasada.
        $this->travelTo('2026-12-06 05:30:00');

        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.date', '2026-12-05')
            ->assertJsonPath('data.dueToday', 1)
            ->assertJsonPath('data.overdue', 0);
    });

    it('pide iniciar sesión', function () {
        auth()->logout();

        $this->getJson('/api/v1/dashboard')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    });
});
