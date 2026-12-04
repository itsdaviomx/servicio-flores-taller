<?php

declare(strict_types=1);

use Tests\Support\Ids;
use Tests\Support\InMemoryServiceRepository;
use Tests\Support\SequentialIdGenerator;
use Workshop\Catalog\Application\DeleteService;
use Workshop\Catalog\Application\PatchService;
use Workshop\Catalog\Application\RegisterService;
use Workshop\Catalog\Application\ServiceInput;
use Workshop\Catalog\Domain\Service;
use Workshop\Catalog\Domain\ServiceDetails;
use Workshop\Catalog\Domain\ServiceId;
use Workshop\Catalog\Domain\ServiceNotFound;
use Workshop\Shared\Application\InvalidInput;
use Workshop\Shared\Domain\Money;

beforeEach(function () {
    $this->services = new InMemoryServiceRepository;

    $this->services->save(Service::register(
        ServiceId::fromString(Ids::PULIDO),
        new ServiceDetails('Pulido general', 'Pulido', Money::fromDecimal('1200.00'), sortOrder: 2),
    ));
});

describe('RegisterService', function () {
    beforeEach(function () {
        $this->register = new RegisterService($this->services, new SequentialIdGenerator(Ids::COFRE));
    });

    it('da de alta el servicio activo, con el ID generado y los datos normalizados', function () {
        $id = $this->register->handle(new ServiceInput(
            name: ' Pintura de cofre ',
            category: 'pintura',
            referencePrice: '3500',
            sortOrder: 1,
        ));

        $service = $this->services->stored(Ids::COFRE);

        expect($id->toString())->toBe(Ids::COFRE)
            ->and($service?->details()->name)->toBe('Pintura de cofre')
            ->and($service?->details()->category)->toBe('Pintura')
            ->and($service?->details()->referencePrice?->toDecimal())->toBe('3500.00')
            ->and($service?->details()->sortOrder)->toBe(1)
            ->and($service?->isActive())->toBeTrue();
    });

    it('puede darlo de alta ya inactivo', function () {
        $this->register->handle(new ServiceInput(name: 'Pintura de cofre', category: 'Pintura', active: false));

        expect($this->services->stored(Ids::COFRE)?->isActive())->toBeFalse();
    });

    it('reporta todos los campos inválidos juntos y no guarda nada', function () {
        $errors = validationErrors(fn () => $this->register->handle(new ServiceInput(
            name: ' ',
            category: null,
            referencePrice: '-5',
            sortOrder: 10000,
        )));

        expect($errors)->toBe([
            'name' => ['Falta el nombre.'],
            'category' => ['Falta la categoría.'],
            'referencePrice' => ['El precio de referencia no puede ser negativo.'],
            'sortOrder' => ['El orden va de 0 a 9999.'],
        ])->and($this->services->count())->toBe(1);
    });

    it('no repite un nombre, aunque cambien las mayúsculas', function () {
        $errors = validationErrors(fn () => $this->register->handle(
            new ServiceInput(name: 'PULIDO GENERAL', category: 'Pulido'),
        ));

        expect($errors)->toBe(['name' => ['Ya existe un servicio con ese nombre.']])
            ->and($this->services->count())->toBe(1);
    });

    it('permite el nombre de un servicio dado de baja', function () {
        (new DeleteService($this->services))->handle(ServiceId::fromString(Ids::PULIDO));

        $this->register->handle(new ServiceInput(name: 'Pulido general', category: 'Pulido'));

        expect($this->services->stored(Ids::COFRE)?->details()->name)->toBe('Pulido general');
    });
});

describe('PatchService', function () {
    beforeEach(function () {
        $this->patch = new PatchService($this->services);
        $this->pulido = ServiceId::fromString(Ids::PULIDO);
    });

    it('cambia solo los campos enviados; null borra el precio', function () {
        $this->patch->handle($this->pulido, ['category' => 'detallado', 'referencePrice' => null]);

        $details = $this->services->stored(Ids::PULIDO)?->details();

        expect($details?->name)->toBe('Pulido general')
            ->and($details?->category)->toBe('Detallado')
            ->and($details?->referencePrice)->toBeNull()
            ->and($details?->sortOrder)->toBe(2);
    });

    it('con sortOrder en null vuelve al orden 0', function () {
        $this->patch->handle($this->pulido, ['sortOrder' => null]);

        expect($this->services->stored(Ids::PULIDO)?->details()->sortOrder)->toBe(0);
    });

    it('desactiva y reactiva el servicio', function () {
        $this->patch->handle($this->pulido, ['active' => false]);
        expect($this->services->stored(Ids::PULIDO)?->isActive())->toBeFalse();

        $this->patch->handle($this->pulido, ['name' => 'Pulido completo']);
        expect($this->services->stored(Ids::PULIDO)?->isActive())->toBeFalse();

        $this->patch->handle($this->pulido, ['active' => true]);
        expect($this->services->stored(Ids::PULIDO)?->isActive())->toBeTrue();
    });

    it('acepta su propio nombre, con otras mayúsculas', function () {
        $this->patch->handle($this->pulido, ['name' => 'Pulido General']);

        expect($this->services->stored(Ids::PULIDO)?->details()->name)->toBe('Pulido General');
    });

    it('no toma el nombre de otro servicio', function () {
        $this->services->save(Service::register(
            ServiceId::fromString(Ids::COFRE),
            new ServiceDetails('Pintura de cofre', 'Pintura'),
        ));

        $errors = validationErrors(fn () => $this->patch->handle($this->pulido, ['name' => 'pintura de cofre']));

        expect($errors)->toBe(['name' => ['Ya existe un servicio con ese nombre.']])
            ->and($this->services->stored(Ids::PULIDO)?->details()->name)->toBe('Pulido general');
    });

    it('valida el resultado con las reglas del alta y no guarda nada', function () {
        $errors = validationErrors(fn () => $this->patch->handle($this->pulido, ['name' => null, 'referencePrice' => 'gratis']));

        expect(array_keys($errors))->toBe(['name', 'referencePrice'])
            ->and($this->services->stored(Ids::PULIDO)?->details()->name)->toBe('Pulido general');
    });

    it('rechaza campos desconocidos y tipos incorrectos', function (array $changes, string $field, string $message) {
        expect(validationErrors(fn () => $this->patch->handle($this->pulido, $changes)))
            ->toBe([$field => [$message]]);
    })->with([
        'campo desconocido' => [['price' => '10'], 'price', 'Este campo no existe en el servicio.'],
        'nombre numérico' => [['name' => 5], 'name', 'Debe ser texto o null.'],
        'orden como texto' => [['sortOrder' => '3'], 'sortOrder', 'Debe ser un número entero o null.'],
        'active en null' => [['active' => null], 'active', 'Debe ser true o false.'],
        'active como texto' => [['active' => 'true'], 'active', 'Debe ser true o false.'],
    ]);

    it('responde que no existe si el servicio no está o fue dado de baja', function () {
        (new DeleteService($this->services))->handle($this->pulido);

        $this->patch->handle($this->pulido, ['name' => 'Otro']);
    })->throws(ServiceNotFound::class);
});

describe('DeleteService', function () {
    it('da de baja el servicio', function () {
        (new DeleteService($this->services))->handle(ServiceId::fromString(Ids::PULIDO));

        expect($this->services->wasDeleted(Ids::PULIDO))->toBeTrue()
            ->and($this->services->count())->toBe(0);
    });

    it('responde que no existe si el ID no está', function () {
        (new DeleteService($this->services))->handle(ServiceId::fromString(Ids::MISSING));
    })->throws(ServiceNotFound::class, 'No existe el servicio '.Ids::MISSING.'.');
});

it('reúne los errores de validación en InvalidInput', function () {
    (new RegisterService($this->services, new SequentialIdGenerator(Ids::COFRE)))->handle(new ServiceInput);
})->throws(InvalidInput::class, '2 campo(s) no cumplen sus reglas.');
