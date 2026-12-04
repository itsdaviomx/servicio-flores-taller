<?php

declare(strict_types=1);

use Tests\Support\Ids;
use Workshop\Catalog\Domain\Service;
use Workshop\Catalog\Domain\ServiceDetails;
use Workshop\Catalog\Domain\ServiceId;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;

it('recorta los textos y pone en mayúscula la primera letra de la categoría', function () {
    $details = new ServiceDetails('  Pulido general ', ' pintura ');

    expect($details->name)->toBe('Pulido general')
        ->and($details->category)->toBe('Pintura')
        ->and($details->referencePrice)->toBeNull()
        ->and($details->sortOrder)->toBe(0);
});

it('no cambia el resto de la categoría', function () {
    expect(ServiceDetails::category('hojalatería y pintura'))->toBe('Hojalatería y pintura')
        ->and(ServiceDetails::category('ÑANDÚ'))->toBe('ÑANDÚ')
        ->and(ServiceDetails::category('ésta'))->toBe('Ésta');
});

it('exige nombre y categoría', function () {
    expect(fn () => ServiceDetails::name('  '))->toThrow(InvalidValue::class, 'Falta el nombre.')
        ->and(fn () => ServiceDetails::category(null))->toThrow(InvalidValue::class, 'Falta la categoría.');
});

it('limita nombre y categoría en caracteres, no en bytes', function () {
    expect(ServiceDetails::name(str_repeat('ñ', 120)))->toHaveLength(120)
        ->and(fn () => ServiceDetails::name(str_repeat('ñ', 121)))
        ->toThrow(InvalidValue::class, 'Máximo 120 caracteres en el nombre.')
        ->and(fn () => ServiceDetails::category(str_repeat('a', 51)))
        ->toThrow(InvalidValue::class, 'Máximo 50 caracteres en la categoría.');
});

it('lee el precio de referencia como importe decimal', function (?string $text, ?string $expected) {
    expect(ServiceDetails::referencePrice($text)?->toDecimal())->toBe($expected);
})->with([
    'con centavos' => ['1250.50', '1250.50'],
    'sin decimales' => ['800', '800.00'],
    'un decimal' => ['99.9', '99.90'],
    'con espacios' => [' 450.00 ', '450.00'],
    'cero' => ['0', '0.00'],
    'el tope' => ['99999999.99', '99999999.99'],
    'vacío' => ['  ', null],
    'null' => [null, null],
]);

it('rechaza precios inválidos, negativos o fuera de la columna', function (string $text, string $message) {
    expect(fn () => ServiceDetails::referencePrice($text))->toThrow(InvalidValue::class, $message);
})->with([
    'con comas' => ['1,250.00', '"1,250.00" no es un importe válido'],
    'tres decimales' => ['10.005', '"10.005" no es un importe válido'],
    'negativo' => ['-1.00', 'El precio de referencia no puede ser negativo.'],
    'arriba del tope' => ['100000000.00', 'El precio de referencia admite hasta 99999999.99.'],
]);

it('valida el precio también al construir con Money', function () {
    new ServiceDetails('Pulido', 'Pulido', Money::fromCents(-100));
})->throws(InvalidValue::class, 'El precio de referencia no puede ser negativo.');

it('acepta el orden de 0 a 9999; sin valor, 0', function () {
    expect(ServiceDetails::sortOrder(null))->toBe(0)
        ->and(ServiceDetails::sortOrder(9999))->toBe(9999)
        ->and(fn () => ServiceDetails::sortOrder(-1))->toThrow(InvalidValue::class, 'El orden va de 0 a 9999.')
        ->and(fn () => ServiceDetails::sortOrder(10000))->toThrow(InvalidValue::class, 'El orden va de 0 a 9999.');
});

it('registra el servicio activo y lo puede desactivar y reactivar', function () {
    $service = Service::register(ServiceId::fromString(Ids::PULIDO), new ServiceDetails('Pulido general', 'Pulido'));

    expect($service->isActive())->toBeTrue();

    $service->deactivate();
    expect($service->isActive())->toBeFalse();

    $service->activate();
    expect($service->isActive())->toBeTrue();
});
