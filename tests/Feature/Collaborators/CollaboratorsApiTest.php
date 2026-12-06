<?php

declare(strict_types=1);

use App\Models\User;
use Tests\Support\Ids;
use Workshop\Collaborators\Infrastructure\Persistence\CollaboratorRecord;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->travelTo('2026-12-05 16:30:00');
});

describe('GET /collaborators', function () {
    beforeEach(function () {
        CollaboratorRecord::factory()->create([
            'id' => Ids::PAINTER, 'contact_name' => 'Pedro Ramírez', 'workshop_name' => 'Pinturas Ramírez',
            'specialty' => 'paint', 'phone' => '5551230101',
        ]);
        CollaboratorRecord::factory()->create([
            'id' => Ids::UPHOLSTERER, 'contact_name' => 'Luis Gómez', 'workshop_name' => null,
            'specialty' => 'upholstery', 'phone' => '5559870202', 'active' => false,
        ]);
    });

    it('lista por nombre del maestro, con sus trabajos abiertos', function () {
        $this->getJson('/api/v1/collaborators')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.*.contactName', ['Luis Gómez', 'Pedro Ramírez'])
            ->assertJsonPath('data.1.openAssignments', 0);
    });

    it('busca por maestro, taller o teléfono', function (string $q, array $expected) {
        $this->getJson('/api/v1/collaborators?q='.urlencode($q))
            ->assertOk()
            ->assertJsonPath('data.*.contactName', $expected);
    })->with([
        'maestro' => ['gómez', ['Luis Gómez']],
        'taller' => ['pinturas', ['Pedro Ramírez']],
        'teléfono con espacios' => ['555 987', ['Luis Gómez']],
    ]);

    it('filtra por activos y por especialidad', function () {
        $this->getJson('/api/v1/collaborators?filter[active]=false')->assertJsonPath('data.*.contactName', ['Luis Gómez']);
        $this->getJson('/api/v1/collaborators?filter[specialty]=paint')->assertJsonPath('data.*.contactName', ['Pedro Ramírez']);
        $this->getJson('/api/v1/collaborators?sort=workshopName')->assertJsonPath('data.*.contactName', ['Pedro Ramírez', 'Luis Gómez']);
    });

    it('rechaza filtros y orden que no existen', function (string $query) {
        $this->getJson("/api/v1/collaborators?{$query}")->assertBadRequest()->assertJsonPath('code', 'INVALID_PARAMETER');
    })->with(['filter[active]=si', 'filter[specialty]=pintura', 'filter[open]=true', 'sort=phone']);
});

describe('POST /collaborators', function () {
    it('crea el colaborador: 201, Location y el teléfono normalizado', function () {
        $response = $this->postJson('/api/v1/collaborators', [
            'contactName' => ' Pedro Ramírez ',
            'workshopName' => 'Pinturas Ramírez',
            'specialty' => 'paint',
            'phone' => '(555) 123-0101',
            'mapsUrl' => 'https://maps.app.goo.gl/Ejemplo123',
        ])->assertCreated();

        $id = $response->json('data.id');

        $response->assertHeader('Location', "http://localhost/api/v1/collaborators/{$id}")
            ->assertExactJson(['data' => [
                'id' => $id,
                'contactName' => 'Pedro Ramírez',
                'workshopName' => 'Pinturas Ramírez',
                'specialty' => 'paint',
                'phone' => '5551230101',
                'whatsapp' => null,
                'address' => null,
                'mapsUrl' => 'https://maps.app.goo.gl/Ejemplo123',
                'notes' => null,
                'active' => true,
                'openAssignments' => 0,
                'createdAt' => '2026-12-05T16:30:00+00:00',
                'updatedAt' => '2026-12-05T16:30:00+00:00',
            ]]);
    });

    it('rechaza tipos incorrectos y campos desconocidos', function () {
        $this->postJson('/api/v1/collaborators', ['contactName' => 'Pedro', 'specialty' => 'paint', 'phone' => 5551230101, 'active' => 'sí', 'rating' => 5])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'phone' => ['Envía el teléfono como texto: "2221234567".'],
                'active' => ['Debe ser true o false.'],
                'rating' => ['Este campo no existe en este endpoint.'],
            ]);
    });

    it('reporta juntos los errores de las reglas', function () {
        $this->postJson('/api/v1/collaborators', ['specialty' => 'pintura', 'whatsapp' => '12', 'mapsUrl' => 'javascript:alert(1)'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonPath('errors', [
                'contactName' => ['Falta el nombre del maestro.'],
                'specialty' => ['Usa bodywork, paint, mechanical, upholstery, glass u other.'],
                'whatsapp' => ['El teléfono debe tener 10 dígitos.'],
                'mapsUrl' => ['El link del mapa debe empezar con https://, como el que copia Google Maps.'],
            ]);
    });
});

describe('PATCH y DELETE /collaborators/{id}', function () {
    beforeEach(function () {
        CollaboratorRecord::factory()->create(['id' => Ids::PAINTER, 'contact_name' => 'Pedro Ramírez', 'specialty' => 'paint']);
    });

    it('aplica JSON Merge Patch y lo desactiva', function () {
        mergePatch('/api/v1/collaborators/'.Ids::PAINTER, ['whatsapp' => '555 222 0303', 'active' => false])
            ->assertOk()
            ->assertJsonPath('data.whatsapp', '5552220303')
            ->assertJsonPath('data.active', false)
            ->assertJsonPath('data.contactName', 'Pedro Ramírez');

        mergePatch('/api/v1/collaborators/'.Ids::PAINTER, ['contactName' => null])
            ->assertUnprocessable()
            ->assertJsonPath('errors.contactName', ['Falta el nombre del maestro.']);
    });

    it('da de baja sin borrar la fila; después ya no existe', function () {
        $this->deleteJson('/api/v1/collaborators/'.Ids::PAINTER)->assertNoContent();

        $this->assertSoftDeleted('collaborators', ['id' => Ids::PAINTER]);
        $this->getJson('/api/v1/collaborators/'.Ids::PAINTER)->assertNotFound()->assertJsonPath('code', 'COLLABORATOR_NOT_FOUND');
        $this->deleteJson('/api/v1/collaborators/'.Ids::PAINTER)->assertNotFound();
    });
});

it('exige sesión', function () {
    auth()->logout();

    $this->getJson('/api/v1/collaborators')->assertUnauthorized();
});
