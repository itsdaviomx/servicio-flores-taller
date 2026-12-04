<?php

declare(strict_types=1);

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Text;

describe('Identifier', function () {
    it('normaliza el UUID a minúsculas', function () {
        expect(CustomerId::fromString('0193A6F0-0000-7000-8000-00000000000A')->toString())
            ->toBe('0193a6f0-0000-7000-8000-00000000000a');
    });

    it('rechaza lo que no es un UUID', function (string $value) {
        CustomerId::fromString($value);
    })->throws(InvalidValue::class)->with([
        '',
        '123',
        '0193a6f0-0000-7000-8000-00000000000',
        '0193a6f0000070008000000000000001',
        'g193a6f0-0000-7000-8000-000000000001',
    ]);

    it('compara por tipo y valor: un cliente nunca es igual a un vehículo', function () {
        $uuid = '0193a6f0-0000-7000-8000-000000000001';

        expect(CustomerId::fromString($uuid)->equals(CustomerId::fromString(strtoupper($uuid))))->toBeTrue()
            ->and(CustomerId::fromString($uuid)->equals(VehicleId::fromString($uuid)))->toBeFalse()
            ->and(CustomerId::fromString($uuid)->equals(CustomerId::fromString('0193a6f0-0000-7000-8000-000000000002')))->toBeFalse();
    });
});

describe('Text', function () {
    it('recorta y convierte el texto vacío en null', function (?string $input, ?string $expected) {
        expect(Text::optional($input, 10, 'el campo'))->toBe($expected);
    })->with([
        [null, null],
        ['', null],
        ["  \t ", null],
        ['  hola ', 'hola'],
    ]);

    it('marca como obligatorio un texto vacío', function () {
        Text::required('  ', 10, 'la marca');
    })->throws(InvalidValue::class, 'Falta la marca.');

    it('limita la longitud después de recortar', function () {
        expect(Text::optional('  '.str_repeat('a', 10).'  ', 10, 'el campo'))->toBe(str_repeat('a', 10))
            ->and(fn () => Text::optional(str_repeat('a', 11), 10, 'el campo'))
            ->toThrow(InvalidValue::class, 'Máximo 10 caracteres en el campo.');
    });
});
