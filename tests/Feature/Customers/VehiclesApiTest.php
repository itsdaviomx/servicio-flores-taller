<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Support\Ids;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->juan = CustomerRecord::factory()->create(['id' => Ids::JUAN, 'name' => 'Juan']);
    $this->ana = CustomerRecord::factory()->create(['id' => Ids::ANA, 'name' => 'Ana']);
});

/** Modelos de los vehículos en `data`, en el orden de la respuesta. */
function vehicleModels(TestResponse $response): array
{
    return array_column($response->json('data'), 'model');
}

describe('POST /vehicles', function () {
    it('registra el vehículo de un cliente, con placas y VIN normalizados', function () {
        $response = $this->postJson('/api/v1/vehicles', [
            'customerId' => Ids::JUAN,
            'make' => 'Nissan',
            'model' => 'Versa',
            'year' => 2019,
            'paintCode' => 'kad',
            'plate' => 'tnm-12-34',
            'vin' => '3n1cn7ad5kl123456',
        ])->assertCreated();

        $id = $response->json('data.id');

        $response
            ->assertHeader('Location', "http://localhost/api/v1/vehicles/{$id}")
            ->assertJson(['data' => [
                'customerId' => Ids::JUAN,
                'customerName' => 'Juan',
                'year' => 2019,
                'paintCode' => 'KAD',
                'plate' => 'TNM1234',
                'vin' => '3N1CN7AD5KL123456',
            ]]);
    });

    it('exige un dueño activo', function (string $customerId, string $message) {
        $this->ana->delete();

        $this->postJson('/api/v1/vehicles', ['customerId' => $customerId, 'make' => 'VW', 'model' => 'Jetta'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.customerId', [$message]);

        $this->assertDatabaseCount('vehicles', 0);
    })->with([
        'no existe' => [Ids::MISSING, 'El cliente no existe o fue dado de baja.'],
        'dado de baja' => [Ids::ANA, 'El cliente no existe o fue dado de baja.'],
        'no es UUID' => ['juan', '"juan" no es un identificador válido.'],
    ]);

    it('exige el año como número entero, no como texto', function () {
        $this->postJson('/api/v1/vehicles', ['customerId' => Ids::JUAN, 'make' => 'VW', 'model' => 'Jetta', 'year' => '2019'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.year', ['Debe ser un número entero.']);
    });
});

describe('GET /vehicles', function () {
    beforeEach(function () {
        VehicleRecord::factory()->create(['customer_id' => Ids::JUAN, 'make' => 'Nissan', 'model' => 'Versa', 'year' => 2019, 'plate' => 'TNM1234', 'created_at' => '2026-01-01 10:00:00']);
        VehicleRecord::factory()->create(['customer_id' => Ids::JUAN, 'make' => 'Honda', 'model' => 'Civic', 'year' => 2015, 'plate' => 'PUC9876', 'created_at' => '2026-01-02 10:00:00']);
        VehicleRecord::factory()->create(['customer_id' => Ids::ANA, 'make' => 'Volkswagen', 'model' => 'Jetta', 'year' => 2022, 'plate' => 'ABC1234', 'created_at' => '2026-01-03 10:00:00']);
    });

    it('lista del más reciente al más antiguo, con el nombre del dueño', function () {
        $response = $this->getJson('/api/v1/vehicles')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.customerName', 'Ana');

        expect(vehicleModels($response))->toBe(['Jetta', 'Civic', 'Versa']);
    });

    it('filtra por cliente y ordena por año', function () {
        $response = $this->getJson('/api/v1/vehicles?filter[customerId]='.Ids::JUAN.'&sort=year');

        expect(vehicleModels($response))->toBe(['Civic', 'Versa']);
    });

    it('busca placas como sea que se escriban, y por marca o modelo', function (string $q, array $expected) {
        expect(vehicleModels($this->getJson('/api/v1/vehicles?q='.urlencode($q))))->toBe($expected);
    })->with([
        'placa con guiones' => ['tnm-12', ['Versa']],
        'placa con espacios' => ['puc 98', ['Civic']],
        'marca' => ['volks', ['Jetta']],
        'modelo' => ['civic', ['Civic']],
        'parte común de dos placas' => ['1234', ['Jetta', 'Versa']],
    ]);

    it('rechaza un filtro de cliente que no es UUID', function () {
        $this->getJson('/api/v1/vehicles?filter[customerId]=juan')
            ->assertStatus(400)
            ->assertJsonStructure(['errors' => ['filter[customerId]']]);
    });
});

describe('GET /vehicles/{id}', function () {
    it('muestra el vehículo y no acepta includes', function () {
        $vehicle = VehicleRecord::factory()->create(['customer_id' => Ids::JUAN]);

        $this->getJson("/api/v1/vehicles/{$vehicle->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $vehicle->id);

        $this->getJson("/api/v1/vehicles/{$vehicle->id}?include=customer")->assertStatus(400);
    });

    it('responde 404 si no existe', function () {
        $this->getJson('/api/v1/vehicles/'.Ids::MISSING)
            ->assertNotFound()
            ->assertJson(['code' => 'VEHICLE_NOT_FOUND']);
    });
});

describe('PUT /vehicles/{id}', function () {
    it('crea con el ID del cliente de la API y luego reemplaza', function () {
        $body = ['customerId' => Ids::JUAN, 'make' => 'Nissan', 'model' => 'Versa'];

        $this->putJson('/api/v1/vehicles/'.Ids::VERSA, $body)->assertCreated();
        $this->putJson('/api/v1/vehicles/'.Ids::VERSA, [...$body, 'customerId' => Ids::ANA])
            ->assertOk()
            ->assertJsonPath('data.customerName', 'Ana');

        $this->assertDatabaseCount('vehicles', 1);
    });

    it('no reutiliza el ID de un vehículo dado de baja (409)', function () {
        $vehicle = VehicleRecord::factory()->create(['customer_id' => Ids::JUAN]);
        $vehicle->delete();

        $this->putJson("/api/v1/vehicles/{$vehicle->id}", ['customerId' => Ids::JUAN, 'make' => 'Nissan', 'model' => 'Versa'])
            ->assertConflict()
            ->assertJson(['code' => 'VEHICLE_DELETED']);
    });
});

describe('PATCH /vehicles/{id}', function () {
    it('transfiere el vehículo a otro cliente con todo y su historial', function () {
        $vehicle = VehicleRecord::factory()->create(['customer_id' => Ids::JUAN, 'model' => 'Versa']);

        mergePatch("/api/v1/vehicles/{$vehicle->id}", ['customerId' => Ids::ANA])
            ->assertOk()
            ->assertJsonPath('data.customerId', Ids::ANA)
            ->assertJsonPath('data.customerName', 'Ana')
            ->assertJsonPath('data.model', 'Versa');

        $this->getJson('/api/v1/customers/'.Ids::JUAN)->assertJsonPath('data.vehicleCount', 0);
        $this->getJson('/api/v1/customers/'.Ids::ANA)->assertJsonPath('data.vehicleCount', 1);
    });

    it('no acepta quitarle el dueño', function () {
        $vehicle = VehicleRecord::factory()->create(['customer_id' => Ids::JUAN]);

        mergePatch("/api/v1/vehicles/{$vehicle->id}", ['customerId' => null])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['customerId']]);
    });

    it('borra un campo opcional con null', function () {
        $vehicle = VehicleRecord::factory()->create(['customer_id' => Ids::JUAN, 'plate' => 'TNM1234', 'year' => 2019]);

        mergePatch("/api/v1/vehicles/{$vehicle->id}", ['plate' => null, 'year' => null])
            ->assertOk()
            ->assertJsonPath('data.plate', null)
            ->assertJsonPath('data.year', null);
    });
});

describe('DELETE /vehicles/{id}', function () {
    it('da de baja el vehículo', function () {
        $vehicle = VehicleRecord::factory()->create(['customer_id' => Ids::JUAN]);

        $this->deleteJson("/api/v1/vehicles/{$vehicle->id}")->assertNoContent();

        $this->assertSoftDeleted($vehicle);
        $this->getJson("/api/v1/vehicles/{$vehicle->id}")->assertNotFound();
        $this->getJson('/api/v1/customers/'.Ids::JUAN)->assertJsonPath('data.vehicleCount', 0);
    });

    it('con una orden abierta responde 409 y no lo da de baja; cerrada, sí', function () {
        $vehicle = VehicleRecord::factory()->create(['customer_id' => Ids::JUAN]);
        $other = VehicleRecord::factory()->create(['customer_id' => Ids::JUAN]);
        $order = $this->postJson('/api/v1/work-orders', ['vehicleId' => $vehicle->id], [
            'Idempotency-Key' => '0193a6fa-0000-7000-8000-000000000001',
        ])->assertCreated()->json('data.id');

        $this->deleteJson("/api/v1/vehicles/{$vehicle->id}")
            ->assertConflict()
            ->assertJsonPath('code', 'VEHICLE_HAS_OPEN_WORK_ORDERS')
            ->assertJsonPath('detail', 'Tiene 1 orden abierta: entrégala o cancélala antes de dar de baja el vehículo.');
        $this->assertNotSoftDeleted($vehicle);

        // Las órdenes de otro vehículo del mismo cliente no cuentan.
        $this->deleteJson("/api/v1/vehicles/{$other->id}")->assertNoContent();

        $this->postJson("/api/v1/work-orders/{$order}/status-changes", ['status' => 'cancelled', 'note' => 'No dejó el carro'], ['If-Match' => '"v1"'])
            ->assertOk();

        $this->deleteJson("/api/v1/vehicles/{$vehicle->id}")->assertNoContent();
    });
});
