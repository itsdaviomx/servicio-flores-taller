<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Support\Ids;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

/** Nombres de los clientes en `data`, en el orden de la respuesta. */
function customerNames(TestResponse $response): array
{
    return array_column($response->json('data'), 'name');
}

describe('GET /customers', function () {
    it('lista ordenado por nombre, con paginación y número de vehículos', function () {
        CustomerRecord::factory()->create(['name' => 'Carlos']);
        $ana = CustomerRecord::factory()->create(['name' => 'Ana']);
        CustomerRecord::factory()->create(['name' => 'Beto']);
        VehicleRecord::factory()->count(2)->create(['customer_id' => $ana->id]);

        $response = $this->getJson('/api/v1/customers')
            ->assertOk()
            ->assertJsonPath('data.0.vehicleCount', 2)
            ->assertJsonPath('meta', ['currentPage' => 1, 'perPage' => 20, 'total' => 3, 'lastPage' => 1])
            ->assertJsonPath('links.prev', null)
            ->assertJsonPath('links.next', null);

        expect(customerNames($response))->toBe(['Ana', 'Beto', 'Carlos'])
            ->and($response->json('data.0'))->not->toHaveKey('vehicles');
    });

    it('pagina y conserva los parámetros en los links', function () {
        CustomerRecord::factory()->count(25)->create();

        $this->getJson('/api/v1/customers?perPage=10&page=2&sort=-createdAt')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.lastPage', 3)
            ->assertJsonPath('links.first', 'http://localhost/api/v1/customers?perPage=10&page=1&sort=-createdAt')
            ->assertJsonPath('links.prev', 'http://localhost/api/v1/customers?perPage=10&page=1&sort=-createdAt')
            ->assertJsonPath('links.next', 'http://localhost/api/v1/customers?perPage=10&page=3&sort=-createdAt')
            ->assertJsonPath('links.last', 'http://localhost/api/v1/customers?perPage=10&page=3&sort=-createdAt');
    });

    it('ordena por los campos permitidos', function () {
        CustomerRecord::factory()->create(['name' => 'Ana', 'created_at' => '2026-01-03 10:00:00']);
        CustomerRecord::factory()->create(['name' => 'Beto', 'created_at' => '2026-01-01 10:00:00']);
        CustomerRecord::factory()->create(['name' => 'Carlos', 'created_at' => '2026-01-02 10:00:00']);

        expect(customerNames($this->getJson('/api/v1/customers?sort=-name')))->toBe(['Carlos', 'Beto', 'Ana'])
            ->and(customerNames($this->getJson('/api/v1/customers?sort=createdAt')))->toBe(['Beto', 'Carlos', 'Ana']);
    });

    it('busca por nombre, correo, RFC o teléfono (con o sin formato)', function (string $q) {
        CustomerRecord::factory()->create([
            'name' => 'Juan Pérez',
            'phone' => '2221234567',
            'email' => 'juan@example.com',
            'tax_id' => 'PEJJ800101AB1',
        ]);
        CustomerRecord::factory()->create(['name' => 'Otra Persona', 'phone' => '5550001111', 'email' => null]);

        expect(customerNames($this->getJson('/api/v1/customers?q='.urlencode($q))))->toBe(['Juan Pérez']);
    })->with([
        'nombre parcial' => 'juan',
        'correo' => 'juan@',
        'RFC' => 'PEJJ8001',
        'teléfono con formato' => '123-45',
        'teléfono completo' => '(222) 123 4567',
    ]);

    it('busca % y _ literalmente, no como comodines', function () {
        CustomerRecord::factory()->create(['name' => 'Pinturas 100% Garantía']);
        CustomerRecord::factory()->create(['name' => 'Taller A_B']);
        CustomerRecord::factory()->create(['name' => 'Taller AXB']);

        expect(customerNames($this->getJson('/api/v1/customers?q=%25')))->toBe(['Pinturas 100% Garantía'])
            ->and(customerNames($this->getJson('/api/v1/customers?q=A_B')))->toBe(['Taller A_B']);
    });

    it('rechaza parámetros fuera de la lista blanca', function (string $query, string $parameter) {
        $this->getJson('/api/v1/customers?'.$query)
            ->assertStatus(400)
            ->assertJson(['code' => 'INVALID_PARAMETER'])
            ->assertJsonStructure(['errors' => [$parameter]]);
    })->with([
        ['perPage=101', 'perPage'],
        ['perPage=0', 'perPage'],
        ['page=0', 'page'],
        ['page=dos', 'page'],
        ['sort=phone', 'sort'],
        ['filter[name]=Juan', 'filter[name]'],
        ['include=vehicles', 'include'],
        ['limit=5', 'limit'],
        ['q='.str_repeat('a', 101), 'q'],
    ]);
});

describe('POST /customers', function () {
    it('crea el cliente: 201, Location y datos normalizados', function () {
        $response = $this->postJson('/api/v1/customers', [
            'name' => '  Ana López ',
            'phone' => '(222) 111-2233',
            'email' => 'Ana@Example.com',
            'taxId' => 'lopa800101ab1',
            'taxRegime' => '612',
            'taxZip' => '72580',
            'cfdiUse' => 'g03',
        ])->assertCreated();

        $id = $response->json('data.id');

        $response
            ->assertHeader('Location', "http://localhost/api/v1/customers/{$id}")
            ->assertJson(['data' => [
                'name' => 'Ana López',
                'phone' => '2221112233',
                'whatsapp' => null,
                'email' => 'ana@example.com',
                'taxId' => 'LOPA800101AB1',
                'cfdiUse' => 'G03',
                'vehicleCount' => 0,
            ]]);

        expect($id)->toBeUuid()
            ->and($response->json('data.createdAt'))->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/');
        $this->assertDatabaseHas('customers', ['id' => $id, 'phone' => '2221112233', 'tax_id' => 'LOPA800101AB1']);
    });

    it('rechaza tipos incorrectos y campos desconocidos (422)', function () {
        $response = $this->postJson('/api/v1/customers', ['name' => 'Juan', 'phone' => 2221234567, 'nickname' => 'Juanito'])
            ->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/problem+json');

        $response->assertExactJson([
            'type' => 'http://localhost/errors/validation-failed',
            'title' => 'La petición tiene datos inválidos',
            'status' => 422,
            'code' => 'VALIDATION_FAILED',
            'detail' => '2 campos no cumplen sus reglas.',
            'errors' => [
                'phone' => ['Debe ser texto.'],
                'nickname' => ['Este campo no existe en este endpoint.'],
            ],
            'correlationId' => $response->headers->get('X-Correlation-Id'),
        ]);
    });

    it('reporta juntos todos los errores de las reglas del negocio (422)', function (array $body) {
        $this->postJson('/api/v1/customers', [...$body, 'phone' => '123', 'taxId' => 'XX'])
            ->assertUnprocessable()
            ->assertJson([
                'code' => 'VALIDATION_FAILED',
                'detail' => '3 campos no cumplen sus reglas.',
                'errors' => [
                    'name' => ['Falta el nombre.'],
                    'phone' => ['El teléfono debe tener 10 dígitos.'],
                    'taxId' => ['El RFC no es válido: 12 o 13 caracteres, como XAXX010101000.'],
                ],
            ]);

        $this->assertDatabaseCount('customers', 0);
    })->with([
        'nombre vacío' => [['name' => '   ']],
        'sin nombre' => [[]],
    ]);
});

describe('GET /customers/{id}', function () {
    it('incluye los vehículos solo si se piden', function () {
        $customer = CustomerRecord::factory()->create(['name' => 'Juan']);
        VehicleRecord::factory()->create(['customer_id' => $customer->id, 'make' => 'Nissan', 'created_at' => '2026-01-01 10:00:00']);
        VehicleRecord::factory()->create(['customer_id' => $customer->id, 'make' => 'Honda', 'created_at' => '2026-01-02 10:00:00']);

        $this->getJson("/api/v1/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.vehicles');

        $this->getJson("/api/v1/customers/{$customer->id}?include=vehicles")
            ->assertOk()
            ->assertJsonPath('data.vehicleCount', 2)
            ->assertJsonPath('data.vehicles.0.make', 'Nissan')
            ->assertJsonPath('data.vehicles.0.customerName', 'Juan')
            ->assertJsonPath('data.vehicles.1.make', 'Honda');
    });

    it('rechaza includes desconocidos', function () {
        $customer = CustomerRecord::factory()->create();

        $this->getJson("/api/v1/customers/{$customer->id}?include=quotes")
            ->assertStatus(400)
            ->assertJsonPath('errors.include.0', 'No se puede incluir "quotes". Opciones: vehicles.');
    });

    it('responde 404 si no existe o fue dado de baja', function () {
        $deleted = CustomerRecord::factory()->create();
        $deleted->delete();

        foreach ([Ids::MISSING, $deleted->id] as $id) {
            $this->getJson("/api/v1/customers/{$id}")
                ->assertNotFound()
                ->assertJson(['code' => 'CUSTOMER_NOT_FOUND']);
        }
    });
});

describe('PUT /customers/{id}', function () {
    it('crea con el ID del cliente de la API y es idempotente', function () {
        $uri = '/api/v1/customers/'.strtoupper(Ids::ANA);
        $body = ['name' => 'Ana', 'phone' => '2221112233'];

        $this->putJson($uri, $body)
            ->assertCreated()
            ->assertHeader('Location', 'http://localhost/api/v1/customers/'.Ids::ANA)
            ->assertJsonPath('data.id', Ids::ANA);

        $this->putJson($uri, $body)
            ->assertOk()
            ->assertJsonPath('data.phone', '2221112233');

        $this->assertDatabaseCount('customers', 1);
    });

    it('reemplaza la representación completa: lo omitido queda vacío', function () {
        $customer = CustomerRecord::factory()->create(['phone' => '2221234567', 'notes' => 'Nota']);

        $this->putJson("/api/v1/customers/{$customer->id}", ['name' => 'Juan'])
            ->assertOk()
            ->assertJsonPath('data.phone', null)
            ->assertJsonPath('data.notes', null);
    });

    it('no reutiliza el ID de un cliente dado de baja (409)', function () {
        $customer = CustomerRecord::factory()->create();
        $customer->delete();

        $this->putJson("/api/v1/customers/{$customer->id}", ['name' => 'Juan'])
            ->assertConflict()
            ->assertJson(['code' => 'CUSTOMER_DELETED']);
    });
});

describe('PATCH /customers/{id}', function () {
    it('aplica JSON Merge Patch y responde la representación completa', function () {
        $customer = CustomerRecord::factory()->create(['name' => 'Juan', 'phone' => '2221234567', 'notes' => 'Nota']);

        mergePatch("/api/v1/customers/{$customer->id}", ['email' => 'Juan@Example.com', 'notes' => null])
            ->assertOk()
            ->assertJson(['data' => [
                'name' => 'Juan',
                'phone' => '2221234567',
                'email' => 'juan@example.com',
                'notes' => null,
            ]]);
    });

    it('valida el resultado con las reglas del alta', function () {
        $customer = CustomerRecord::factory()->create(['name' => 'Juan']);

        mergePatch("/api/v1/customers/{$customer->id}", ['name' => null])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name', ['Falta el nombre.']);

        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'name' => 'Juan']);
    });

    it('responde 404 si el cliente no existe', function () {
        mergePatch('/api/v1/customers/'.Ids::MISSING, ['name' => 'Ana'])
            ->assertNotFound()
            ->assertJson(['code' => 'CUSTOMER_NOT_FOUND']);
    });
});

describe('DELETE /customers/{id}', function () {
    it('da de baja al cliente y a sus vehículos, sin borrar el historial', function () {
        $customer = CustomerRecord::factory()->create();
        $vehicle = VehicleRecord::factory()->create(['customer_id' => $customer->id]);
        $other = VehicleRecord::factory()->create();

        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertNoContent();

        $this->assertSoftDeleted($customer);
        $this->assertSoftDeleted($vehicle);
        $this->assertNotSoftDeleted($other);
        $this->getJson("/api/v1/customers/{$customer->id}")->assertNotFound();
        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertNotFound();
        $this->getJson('/api/v1/customers')->assertJsonPath('meta.total', 1);
    });

    it('con una orden abierta responde 409 y no da de baja nada; cerrada, sí', function () {
        $customer = CustomerRecord::factory()->create();
        $vehicle = VehicleRecord::factory()->create(['customer_id' => $customer->id]);
        $order = openOrderFor($vehicle->id, 1);

        $this->deleteJson("/api/v1/customers/{$customer->id}")
            ->assertConflict()
            ->assertJsonPath('code', 'CUSTOMER_HAS_OPEN_WORK_ORDERS')
            ->assertJsonPath('detail', 'Tiene 1 orden abierta (suya o de uno de sus vehículos): entrégala o cancélala antes de dar de baja al cliente.');

        $this->assertNotSoftDeleted($customer);
        $this->assertNotSoftDeleted($vehicle);

        $this->postJson("/api/v1/work-orders/{$order}/status-changes", ['status' => 'cancelled', 'note' => 'No dejó el carro'], ['If-Match' => '"v1"'])
            ->assertOk();

        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertNoContent();
        $this->assertSoftDeleted($vehicle);
    });

    it('cuenta la orden abierta de un vehículo que compró, aunque siga a nombre del dueño anterior', function () {
        $seller = CustomerRecord::factory()->create();
        $buyer = CustomerRecord::factory()->create();
        $vehicle = VehicleRecord::factory()->create(['customer_id' => $seller->id]);
        openOrderFor($vehicle->id, 1);
        openOrderFor(VehicleRecord::factory()->create(['customer_id' => $seller->id])->id, 2);

        mergePatch("/api/v1/vehicles/{$vehicle->id}", ['customerId' => $buyer->id])->assertOk();

        $this->deleteJson("/api/v1/customers/{$buyer->id}")
            ->assertConflict()
            ->assertJsonPath('code', 'CUSTOMER_HAS_OPEN_WORK_ORDERS');
        $this->deleteJson("/api/v1/customers/{$seller->id}")
            ->assertConflict()
            ->assertJsonPath('detail', 'Tiene 2 órdenes abiertas (suyas o de sus vehículos): entrégalas o cancélalas antes de dar de baja al cliente.');

        // Las de otros clientes no cuentan.
        $this->deleteJson('/api/v1/customers/'.CustomerRecord::factory()->create()->id)->assertNoContent();
    });
});

/** Recibe el carro: abre una orden y devuelve su ID. */
function openOrderFor(string $vehicleId, int $key): string
{
    return test()->postJson('/api/v1/work-orders', ['vehicleId' => $vehicleId], [
        'Idempotency-Key' => sprintf('0193a6f9-0000-7000-8000-%012d', $key),
    ])->assertCreated()->json('data.id');
}
