<?php

declare(strict_types=1);

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\Plate;
use Workshop\Customers\Domain\Vehicle;
use Workshop\Customers\Domain\VehicleDetails;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Customers\Domain\Vin;
use Workshop\Shared\Domain\InvalidValue;

describe('Plate', function () {
    it('guarda las placas en mayúsculas, sin espacios ni guiones', function (string $input, string $expected) {
        expect(Plate::fromString($input)->toString())->toBe($expected);
    })->with([
        ['tnm-12-34', 'TNM1234'],
        ['ABC 123 D', 'ABC123D'],
        ['puc1234', 'PUC1234'],
    ]);

    it('rechaza placas con longitud o caracteres inválidos', function (string $input) {
        Plate::fromString($input);
    })->throws(InvalidValue::class, 'Las placas llevan de 5 a 10 letras y números.')->with([
        'AB1',
        'ABC12345678',
        'ABC-12#',
    ]);
});

describe('Vin', function () {
    it('acepta 17 caracteres y los pasa a mayúsculas', function () {
        expect(Vin::fromString('1hgcm8263 3a004352')->toString())->toBe('1HGCM82633A004352');
    });

    it('rechaza VIN con I, O, Q o longitud distinta de 17', function (string $input) {
        Vin::fromString($input);
    })->throws(InvalidValue::class)->with([
        '1HGCM82633A00435',
        '1HGCM82633A0043521',
        'IHGCM82633A004352',
        '1HGCM82633AO04352',
        '1HGCM82633A00435Q',
    ]);
});

describe('VehicleDetails', function () {
    it('recorta textos y pasa la clave de pintura a mayúsculas', function () {
        $details = new VehicleDetails('  Nissan ', ' Versa ', 2019, ' Gris ', 'kad', notes: '  ');

        expect($details->make)->toBe('Nissan')
            ->and($details->model)->toBe('Versa')
            ->and($details->color)->toBe('Gris')
            ->and($details->paintCode)->toBe('KAD')
            ->and($details->notes)->toBeNull();
    });

    it('exige marca y modelo', function (string $make, string $model, string $message) {
        expect(fn () => new VehicleDetails($make, $model))->toThrow(InvalidValue::class, $message);
    })->with([
        ['', 'Versa', 'Falta la marca.'],
        ['Nissan', '   ', 'Falta el modelo.'],
    ]);

    it('limita el año a un rango razonable', function (int $year, bool $valid) {
        $build = fn () => new VehicleDetails('Nissan', 'Versa', $year);

        $valid ? expect($build()->year)->toBe($year) : expect($build)->toThrow(InvalidValue::class);
    })->with([
        [1899, false],
        [1900, true],
        [2100, true],
        [2101, false],
    ]);
});

describe('Vehicle', function () {
    it('cambia de dueño sin cambiar su identidad', function () {
        $vehicle = Vehicle::register(
            VehicleId::fromString('0193a6f0-0000-7000-8000-00000000000a'),
            CustomerId::fromString('0193a6f0-0000-7000-8000-000000000001'),
            new VehicleDetails('Nissan', 'Versa'),
        );

        $vehicle->transferTo(CustomerId::fromString('0193a6f0-0000-7000-8000-000000000002'));

        expect($vehicle->ownerId()->toString())->toBe('0193a6f0-0000-7000-8000-000000000002')
            ->and($vehicle->id()->toString())->toBe('0193a6f0-0000-7000-8000-00000000000a');
    });
});
