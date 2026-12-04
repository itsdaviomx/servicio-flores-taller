<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Support\Ids;
use Workshop\Catalog\Infrastructure\Persistence\ServiceRecord;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

/** Nombres de los servicios en `data`, en el orden de la respuesta. */
function serviceNames(TestResponse $response): array
{
    return array_column($response->json('data'), 'name');
}

describe('GET /services', function () {
    it('lista por categoría, orden y nombre, con el dinero como texto', function () {
        ServiceRecord::factory()->create(['name' => 'Pintura de cofre', 'category' => 'Pintura', 'sort_order' => 2, 'reference_price' => '3500.00']);
        ServiceRecord::factory()->create(['name' => 'Pintura de toldo', 'category' => 'Pintura', 'sort_order' => 1]);
        ServiceRecord::factory()->create(['name' => 'Enderezado de puerta', 'category' => 'Hojalatería', 'reference_price' => null]);
        ServiceRecord::factory()->create(['name' => 'Pintura de cajuela', 'category' => 'Pintura', 'sort_order' => 2]);

        $response = $this->getJson('/api/v1/services')
            ->assertOk()
            ->assertJsonPath('meta', ['currentPage' => 1, 'perPage' => 20, 'total' => 4, 'lastPage' => 1])
            ->assertJsonPath('data.0.referencePrice', null)
            ->assertJsonPath('data.3.referencePrice', '3500.00')
            ->assertJsonPath('data.3.sortOrder', 2)
            ->assertJsonPath('data.3.active', true);

        expect(serviceNames($response))->toBe([
            'Enderezado de puerta',
            'Pintura de toldo',
            'Pintura de cajuela',
            'Pintura de cofre',
        ]);
    });

    it('filtra por activos o inactivos', function () {
        ServiceRecord::factory()->create(['name' => 'Pulido general']);
        ServiceRecord::factory()->inactive()->create(['name' => 'Pulido de faros']);

        expect(serviceNames($this->getJson('/api/v1/services?filter[active]=true')))->toBe(['Pulido general'])
            ->and(serviceNames($this->getJson('/api/v1/services?filter[active]=false')))->toBe(['Pulido de faros'])
            ->and($this->getJson('/api/v1/services')->json('meta.total'))->toBe(2);
    });

    it('busca por nombre o categoría', function (string $q, array $expected) {
        ServiceRecord::factory()->create(['name' => 'Pulido general', 'category' => 'Pulido']);
        ServiceRecord::factory()->create(['name' => 'Pintura de cofre', 'category' => 'Pintura']);
        ServiceRecord::factory()->create(['name' => 'Enderezado de puerta', 'category' => 'Hojalatería']);

        expect(serviceNames($this->getJson('/api/v1/services?q='.urlencode($q))))->toBe($expected);
    })->with([
        'nombre parcial' => ['cofre', ['Pintura de cofre']],
        'categoría' => ['hojala', ['Enderezado de puerta']],
        'ambos' => ['pul', ['Pulido general']],
    ]);

    it('ordena por los campos permitidos', function () {
        ServiceRecord::factory()->create(['name' => 'B', 'created_at' => '2026-01-01 10:00:00']);
        ServiceRecord::factory()->create(['name' => 'A', 'created_at' => '2026-01-02 10:00:00']);

        expect(serviceNames($this->getJson('/api/v1/services?sort=name')))->toBe(['A', 'B'])
            ->and(serviceNames($this->getJson('/api/v1/services?sort=-createdAt')))->toBe(['A', 'B'])
            ->and(serviceNames($this->getJson('/api/v1/services?sort=createdAt')))->toBe(['B', 'A']);
    });

    it('no lista los servicios dados de baja', function () {
        ServiceRecord::factory()->create(['name' => 'Pulido general']);
        ServiceRecord::factory()->create(['name' => 'Pulido de faros'])->delete();

        expect(serviceNames($this->getJson('/api/v1/services')))->toBe(['Pulido general']);
    });

    it('rechaza parámetros fuera de la lista blanca', function (string $query, string $parameter) {
        $this->getJson('/api/v1/services?'.$query)
            ->assertStatus(400)
            ->assertJson(['code' => 'INVALID_PARAMETER'])
            ->assertJsonStructure(['errors' => [$parameter]]);
    })->with([
        ['filter[active]=1', 'filter[active]'],
        ['filter[active]=si', 'filter[active]'],
        ['filter[category]=Pintura', 'filter[category]'],
        ['sort=referencePrice', 'sort'],
        ['include=quotes', 'include'],
        ['perPage=101', 'perPage'],
    ]);
});

describe('POST /services', function () {
    it('crea el servicio: 201, Location, datos normalizados y activo', function () {
        $response = $this->postJson('/api/v1/services', [
            'name' => '  Pintura de cofre ',
            'category' => 'pintura',
            'referencePrice' => '3500',
        ])->assertCreated();

        $id = $response->json('data.id');

        $response
            ->assertHeader('Location', "http://localhost/api/v1/services/{$id}")
            ->assertJson(['data' => [
                'name' => 'Pintura de cofre',
                'category' => 'Pintura',
                'referencePrice' => '3500.00',
                'sortOrder' => 0,
                'active' => true,
            ]]);

        expect($id)->toBeUuid();
        $this->assertDatabaseHas('services', ['id' => $id, 'category' => 'Pintura', 'active' => true]);
    });

    it('acepta sortOrder y active', function () {
        $this->postJson('/api/v1/services', ['name' => 'Pulido de faros', 'category' => 'Pulido', 'sortOrder' => 3, 'active' => false])
            ->assertCreated()
            ->assertJson(['data' => ['sortOrder' => 3, 'active' => false, 'referencePrice' => null]]);
    });

    it('rechaza tipos incorrectos y campos desconocidos (422)', function () {
        $response = $this->postJson('/api/v1/services', [
            'name' => 'Pulido',
            'category' => 'Pulido',
            'referencePrice' => 1250.5,
            'sortOrder' => '1',
            'active' => 'true',
            'price' => '10',
        ])->assertUnprocessable()->assertHeader('Content-Type', 'application/problem+json');

        $response->assertExactJson([
            'type' => 'http://localhost/errors/validation-failed',
            'title' => 'La petición tiene datos inválidos',
            'status' => 422,
            'code' => 'VALIDATION_FAILED',
            'detail' => '4 campos no cumplen sus reglas.',
            'errors' => [
                'referencePrice' => ['Envía el importe como texto, por ejemplo "1250.00".'],
                'sortOrder' => ['Debe ser un número entero.'],
                'active' => ['Debe ser true o false.'],
                'price' => ['Este campo no existe en este endpoint.'],
            ],
            'correlationId' => $response->headers->get('X-Correlation-Id'),
        ]);
        $this->assertDatabaseCount('services', 0);
    });

    it('reporta juntos todos los errores de las reglas del negocio (422)', function () {
        $this->postJson('/api/v1/services', ['name' => ' ', 'referencePrice' => '12.345', 'sortOrder' => -1])
            ->assertUnprocessable()
            ->assertJson([
                'code' => 'VALIDATION_FAILED',
                'errors' => [
                    'name' => ['Falta el nombre.'],
                    'category' => ['Falta la categoría.'],
                    'referencePrice' => ['"12.345" no es un importe válido: usa hasta 10 enteros y 2 decimales.'],
                    'sortOrder' => ['El orden va de 0 a 9999.'],
                ],
            ]);
    });

    it('no repite el nombre de otro servicio vigente', function () {
        ServiceRecord::factory()->create(['name' => 'Pulido general']);

        $this->postJson('/api/v1/services', ['name' => 'pulido GENERAL', 'category' => 'Pulido'])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['name' => ['Ya existe un servicio con ese nombre.']]);
    });

    it('permite el nombre de un servicio dado de baja', function () {
        ServiceRecord::factory()->create(['name' => 'Pulido general'])->delete();

        $this->postJson('/api/v1/services', ['name' => 'Pulido general', 'category' => 'Pulido'])->assertCreated();
    });

    it('no admite PUT: los servicios no se crean con ID del cliente', function () {
        $this->putJson('/api/v1/services/'.Ids::PULIDO, ['name' => 'Pulido', 'category' => 'Pulido'])
            ->assertStatus(405)
            ->assertJson(['code' => 'METHOD_NOT_ALLOWED']);
    });
});

describe('GET /services/{id}', function () {
    it('devuelve el servicio', function () {
        $service = ServiceRecord::factory()->create(['name' => 'Pulido general', 'reference_price' => '1200.50']);

        $this->getJson("/api/v1/services/{$service->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $service->id)
            ->assertJsonPath('data.referencePrice', '1200.50');
    });

    it('responde 404 si no existe, fue dado de baja o el ID no es UUID', function () {
        $deleted = ServiceRecord::factory()->create();
        $deleted->delete();

        $this->getJson('/api/v1/services/'.Ids::MISSING)->assertNotFound()->assertJson(['code' => 'SERVICE_NOT_FOUND']);
        $this->getJson("/api/v1/services/{$deleted->id}")->assertNotFound()->assertJson(['code' => 'SERVICE_NOT_FOUND']);
        $this->getJson('/api/v1/services/123')->assertNotFound()->assertJson(['code' => 'NOT_FOUND']);
    });

    it('rechaza parámetros que el detalle no tiene', function () {
        $service = ServiceRecord::factory()->create();

        $this->getJson("/api/v1/services/{$service->id}?include=quotes")
            ->assertStatus(400)
            ->assertJson(['code' => 'INVALID_PARAMETER']);
    });
});

describe('PATCH /services/{id}', function () {
    it('aplica JSON Merge Patch y responde la representación completa', function () {
        $service = ServiceRecord::factory()->create([
            'name' => 'Pulido general',
            'category' => 'Pulido',
            'reference_price' => '1200.00',
            'sort_order' => 2,
        ]);

        mergePatch("/api/v1/services/{$service->id}", ['referencePrice' => null, 'active' => false])
            ->assertOk()
            ->assertJson(['data' => [
                'name' => 'Pulido general',
                'category' => 'Pulido',
                'referencePrice' => null,
                'sortOrder' => 2,
                'active' => false,
            ]]);

        $this->assertDatabaseHas('services', ['id' => $service->id, 'reference_price' => null, 'active' => false]);
    });

    it('valida el resultado con las reglas del alta', function () {
        $service = ServiceRecord::factory()->create(['name' => 'Pulido general']);

        mergePatch("/api/v1/services/{$service->id}", ['name' => null, 'active' => null])
            ->assertUnprocessable()
            ->assertJsonPath('errors.active', ['Debe ser true o false.']);

        mergePatch("/api/v1/services/{$service->id}", ['name' => null])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name', ['Falta el nombre.']);

        $this->assertDatabaseHas('services', ['id' => $service->id, 'name' => 'Pulido general']);
    });

    it('no toma el nombre de otro servicio', function () {
        ServiceRecord::factory()->create(['name' => 'Pintura de cofre']);
        $service = ServiceRecord::factory()->create(['name' => 'Pulido general']);

        mergePatch("/api/v1/services/{$service->id}", ['name' => 'Pintura de cofre'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name', ['Ya existe un servicio con ese nombre.']);
    });

    it('exige application/merge-patch+json', function () {
        $service = ServiceRecord::factory()->create();

        $this->patchJson("/api/v1/services/{$service->id}", ['active' => false])->assertStatus(415);
    });

    it('responde 404 si el servicio no existe', function () {
        mergePatch('/api/v1/services/'.Ids::MISSING, ['name' => 'Pulido'])
            ->assertNotFound()
            ->assertJson(['code' => 'SERVICE_NOT_FOUND']);
    });
});

describe('DELETE /services/{id}', function () {
    it('da de baja el servicio sin borrar la fila', function () {
        $service = ServiceRecord::factory()->create();
        $other = ServiceRecord::factory()->create();

        $this->deleteJson("/api/v1/services/{$service->id}")->assertNoContent();

        $this->assertSoftDeleted($service);
        $this->assertNotSoftDeleted($other);
        $this->getJson("/api/v1/services/{$service->id}")->assertNotFound();
        $this->deleteJson("/api/v1/services/{$service->id}")->assertNotFound();
        $this->getJson('/api/v1/services')->assertJsonPath('meta.total', 1);
    });
});

it('exige sesión', function () {
    auth()->guard('web')->logout();

    $this->getJson('/api/v1/services')->assertUnauthorized()->assertJson(['code' => 'UNAUTHENTICATED']);
});
