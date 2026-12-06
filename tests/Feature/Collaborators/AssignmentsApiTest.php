<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Testing\TestResponse;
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
    CollaboratorRecord::factory()->create([
        'id' => Ids::UPHOLSTERER, 'contact_name' => 'Luis Gómez', 'workshop_name' => null,
        'specialty' => 'upholstery', 'phone' => null, 'whatsapp' => '5559870202',
    ]);
});

function assignmentKey(int $n = 1): string
{
    return sprintf('0193a6f4-0000-7000-8000-%012d', $n);
}

function workshopOrder(int $key = 900): string
{
    return test()->postJson('/api/v1/work-orders', [
        'vehicleId' => Ids::VERSA,
        'items' => [['description' => 'Pintura de cofre', 'unitPrice' => '4500.00']],
    ], ['Idempotency-Key' => assignmentKey($key)])->assertCreated()->json('data.id');
}

/** @param  array<string, mixed>  $body */
function assignTo(string $order, array $body = [], int $key = 1): TestResponse
{
    return test()->postJson("/api/v1/work-orders/{$order}/assignments", [
        'collaboratorId' => Ids::PAINTER,
        'scope' => 'Pintar cofre',
        'vehicleLocation' => 'collaborator',
        ...$body,
    ], ['Idempotency-Key' => assignmentKey($key)]);
}

/** @param  array<string, mixed>  $body */
function assignmentAction(string $id, string $action, array $body, int $version): TestResponse
{
    return test()->postJson("/api/v1/assignments/{$id}/{$action}", $body, ['If-Match' => "\"v{$version}\""]);
}

/** @param  array<string, mixed>  $changes */
function patchAssignmentVia(string $id, array $changes, ?int $version): TestResponse
{
    return test()->json('PATCH', "/api/v1/assignments/{$id}", $changes, [
        'CONTENT_TYPE' => 'application/merge-patch+json',
        ...($version === null ? [] : ['If-Match' => "\"v{$version}\""]),
    ]);
}

function deliverOrder(string $order, int $version): TestResponse
{
    return test()->postJson("/api/v1/work-orders/{$order}/status-changes", ['status' => 'delivered'], ['If-Match' => "\"v{$version}\""]);
}

describe('POST /work-orders/{id}/assignments', function () {
    it('manda el trabajo hoy y responde la asignación completa', function () {
        $order = workshopOrder();
        $response = assignTo($order, ['expectedBackOn' => '2026-12-09', 'agreedCost' => '2500', 'notes' => 'Lleva la pintura'])
            ->assertCreated()
            ->assertHeader('ETag', '"v1"');

        $id = $response->json('data.id');

        $response->assertHeader('Location', "http://localhost/api/v1/assignments/{$id}")
            ->assertExactJson(['data' => [
                'id' => $id,
                'workOrder' => ['id' => $order, 'number' => 'ORD-2026-0001', 'status' => 'received'],
                'customerName' => 'Juan Pérez',
                'vehicle' => ['make' => 'Nissan', 'model' => 'Versa', 'year' => 2019, 'plate' => 'TNM1234'],
                'collaborator' => [
                    'id' => Ids::PAINTER,
                    'contactName' => 'Pedro Ramírez',
                    'workshopName' => 'Pinturas Ramírez',
                    'specialty' => 'paint',
                    'phone' => '5551230101',
                    'whatsapp' => null,
                ],
                'scope' => 'Pintar cofre',
                'vehicleLocation' => 'collaborator',
                'status' => 'open',
                'sentOn' => '2026-12-05',
                'expectedBackOn' => '2026-12-09',
                'finishedOn' => null,
                'agreedCost' => '2500.00',
                'notes' => 'Lleva la pintura',
                'cancelledAt' => null,
                'cancellationReason' => null,
                'version' => 1,
                'createdAt' => '2026-12-05T16:30:00+00:00',
                'updatedAt' => '2026-12-05T16:30:00+00:00',
            ]]);
    });

    it('exige Idempotency-Key y, repetida, no manda dos veces', function () {
        $order = workshopOrder();

        $this->postJson("/api/v1/work-orders/{$order}/assignments", ['collaboratorId' => Ids::PAINTER])
            ->assertBadRequest()
            ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');

        $first = assignTo($order)->assertCreated();

        assignTo($order)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertDatabaseCount('assignments', 1);
    });

    it('valida tipos y luego las reglas, todas juntas', function () {
        $order = workshopOrder();

        assignTo($order, ['agreedCost' => 2500, 'status' => 'open'])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'agreedCost' => ['Envía el importe como texto, por ejemplo "2500.00".'],
                'status' => ['Este campo no existe en este endpoint.'],
            ]);

        assignTo($order, ['collaboratorId' => Ids::MISSING, 'scope' => ' ', 'vehicleLocation' => 'afuera', 'sentOn' => '2026-12-06'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonPath('errors', [
                'collaboratorId' => ['Ese colaborador no existe o fue dado de baja.'],
                'scope' => ['Escribe qué se le mandó a hacer.'],
                'vehicleLocation' => ['Usa collaborator (el carro sale) o shop (el maestro viene).'],
                'sentOn' => ['La fecha en que se mandó no puede ser futura.'],
            ]);
    });

    it('no manda trabajo de una orden que no existe o ya se entregó', function () {
        assignTo(Ids::MISSING)->assertNotFound()->assertJsonPath('code', 'WORK_ORDER_NOT_FOUND');

        $order = workshopOrder();
        deliverOrder($order, 1)->assertOk();

        assignTo($order)->assertConflict()
            ->assertJsonPath('code', 'WORK_ORDER_CLOSED')
            ->assertJsonPath('detail', 'La orden ORD-2026-0001 ya está entregada; no se le mandan trabajos.');
    });

    it('el carro está en un solo taller; un maestro que viene no lo mueve', function () {
        $order = workshopOrder();
        assignTo($order)->assertCreated();

        assignTo($order, ['collaboratorId' => Ids::UPHOLSTERER], key: 2)
            ->assertConflict()
            ->assertJsonPath('code', 'VEHICLE_ALREADY_OUT')
            ->assertJsonPath('detail', 'El carro de la orden ORD-2026-0001 ya está con Pinturas Ramírez (Pedro Ramírez). Registra que regresó antes de mandarlo a otro taller.');

        assignTo($order, ['collaboratorId' => Ids::UPHOLSTERER, 'vehicleLocation' => 'shop', 'scope' => 'Tapizar asientos'], key: 3)->assertCreated();
    });
});

describe('Dónde está el carro', function () {
    it('la orden dice con quién está y se filtra; no se entrega hasta que regresa', function () {
        $order = workshopOrder();
        $other = workshopOrder(key: 901);
        $id = assignTo($order, ['expectedBackOn' => '2026-12-09'])->json('data.id');

        $this->getJson("/api/v1/work-orders/{$order}")
            ->assertJsonPath('data.atCollaborator', [
                'assignmentId' => $id,
                'collaboratorId' => Ids::PAINTER,
                'contactName' => 'Pedro Ramírez',
                'workshopName' => 'Pinturas Ramírez',
                'sentOn' => '2026-12-05',
                'expectedBackOn' => '2026-12-09',
            ]);
        $this->getJson("/api/v1/work-orders/{$other}")->assertJsonPath('data.atCollaborator', null);
        $this->getJson('/api/v1/work-orders?filter[location]=collaborator')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $order);

        deliverOrder($order, 1)
            ->assertConflict()
            ->assertJsonPath('code', 'VEHICLE_AT_COLLABORATOR')
            ->assertJsonPath('detail', 'El carro sigue con Pinturas Ramírez (Pedro Ramírez). Registra que regresó antes de entregarlo.');

        assignmentAction($id, 'completion', [], 1)->assertOk()->assertJsonPath('data.status', 'done');

        $this->getJson("/api/v1/work-orders/{$order}")->assertJsonPath('data.atCollaborator', null);
        deliverOrder($order, 1)->assertOk()->assertJsonPath('data.status', 'delivered');
    });

    it('GET /assignments?filter[open]=true lista lo que está con cada maestro', function () {
        $order = workshopOrder();
        $out = assignTo($order, ['expectedBackOn' => '2026-12-09'])->json('data.id');
        $here = assignTo($order, ['collaboratorId' => Ids::UPHOLSTERER, 'vehicleLocation' => 'shop', 'scope' => 'Tapizar', 'sentOn' => '2026-12-03'], key: 2)
            ->json('data.id');
        $done = assignTo($order, ['collaboratorId' => Ids::UPHOLSTERER, 'vehicleLocation' => 'shop', 'scope' => 'Volante', 'sentOn' => '2026-12-01'], key: 3)
            ->json('data.id');
        assignmentAction($done, 'completion', ['finishedOn' => '2026-12-02'], 1)->assertOk();

        $this->getJson('/api/v1/assignments')->assertJsonPath('data.*.id', [$out, $here, $done]);
        $this->getJson('/api/v1/assignments?filter[open]=true&sort=sentOn')->assertJsonPath('data.*.id', [$here, $out]);
        $this->getJson('/api/v1/assignments?filter[open]=true&filter[vehicleLocation]=collaborator')->assertJsonPath('data.*.id', [$out]);
        $this->getJson('/api/v1/assignments?filter[collaboratorId]='.Ids::UPHOLSTERER)->assertJsonPath('data.*.id', [$here, $done]);
        $this->getJson('/api/v1/assignments?sort=expectedBackOn')->assertJsonPath('data.0.id', $out);

        $this->getJson('/api/v1/collaborators/'.Ids::UPHOLSTERER)->assertJsonPath('data.openAssignments', 1);
        $this->getJson("/api/v1/work-orders/{$order}/assignments")->assertJsonPath('data.*.id', [$done, $here, $out]);
        $this->getJson("/api/v1/work-orders/{$order}/assignments?sort=-sentOn")->assertJsonPath('data.*.id', [$out, $here, $done]);
    });

    it('rechaza filtros mal formados y órdenes que no existen', function (string $uri, int $status) {
        $this->getJson($uri)->assertStatus($status);
    })->with([
        ['/api/v1/assignments?filter[open]=false', 400],
        ['/api/v1/assignments?filter[collaboratorId]=pedro', 400],
        ['/api/v1/assignments?filter[vehicleLocation]=fuera', 400],
        ['/api/v1/assignments?q=cofre', 400],
        ['/api/v1/assignments/'.Ids::MISSING, 404],
        ['/api/v1/work-orders/'.Ids::MISSING.'/assignments', 404],
        ['/api/v1/work-orders/'.Ids::ORDER.'/assignments?sort=expectedBackOn', 400],
    ]);
});

describe('Corregir, terminar y cancelar', function () {
    beforeEach(function () {
        $this->id = assignTo(workshopOrder(), ['agreedCost' => '2500.00'])->json('data.id');
    });

    it('corrige con Merge Patch e If-Match', function () {
        patchAssignmentVia($this->id, ['scope' => 'x'], null)->assertStatus(428);

        patchAssignmentVia($this->id, ['scope' => 'Pintar cofre y defensa', 'agreedCost' => null, 'collaboratorId' => Ids::UPHOLSTERER], 1)
            ->assertOk()
            ->assertHeader('ETag', '"v2"')
            ->assertJsonPath('data.scope', 'Pintar cofre y defensa')
            ->assertJsonPath('data.agreedCost', null)
            ->assertJsonPath('data.collaborator.contactName', 'Luis Gómez');

        patchAssignmentVia($this->id, ['scope' => 'Otra cosa'], 1)
            ->assertStatus(412)
            ->assertJsonPath('code', 'PRECONDITION_FAILED');
    });

    it('termina el día indicado, dentro de lo posible', function () {
        assignmentAction($this->id, 'completion', ['finishedOn' => '2026-12-06'], 1)
            ->assertUnprocessable()
            ->assertJsonPath('errors.finishedOn', ['La fecha en que terminó no puede ser futura.']);

        assignmentAction($this->id, 'completion', ['finishedOn' => '2026-12-05'], 1)
            ->assertOk()
            ->assertHeader('ETag', '"v2"')
            ->assertJsonPath('data.status', 'done')
            ->assertJsonPath('data.finishedOn', '2026-12-05');

        assignmentAction($this->id, 'cancellation', ['reason' => 'x'], 2)->assertConflict()->assertJsonPath('code', 'ASSIGNMENT_CLOSED');
        patchAssignmentVia($this->id, ['notes' => 'x'], 2)->assertConflict()->assertJsonPath('code', 'ASSIGNMENT_CLOSED');
    });

    it('cancela con motivo y el carro vuelve a estar en el taller', function () {
        assignmentAction($this->id, 'cancellation', [], 1)
            ->assertUnprocessable()
            ->assertJsonPath('errors.reason', ['Escribe por qué se cancela.']);

        assignmentAction($this->id, 'cancellation', ['reason' => 'El maestro no tenía tiempo'], 1)
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellationReason', 'El maestro no tenía tiempo')
            ->assertJsonPath('data.cancelledAt', '2026-12-05T16:30:00+00:00');

        $this->getJson('/api/v1/work-orders?filter[location]=collaborator')->assertJsonPath('meta.total', 0);
    });

    it('no da de baja al maestro con trabajo abierto', function () {
        $this->deleteJson('/api/v1/collaborators/'.Ids::PAINTER)
            ->assertConflict()
            ->assertJsonPath('code', 'COLLABORATOR_HAS_OPEN_ASSIGNMENTS');

        assignmentAction($this->id, 'completion', [], 1)->assertOk();
        $this->deleteJson('/api/v1/collaborators/'.Ids::PAINTER)->assertNoContent();

        // La asignación lo sigue nombrando: es historial.
        $this->getJson("/api/v1/assignments/{$this->id}")->assertOk()->assertJsonPath('data.collaborator.contactName', 'Pedro Ramírez');
    });
});
