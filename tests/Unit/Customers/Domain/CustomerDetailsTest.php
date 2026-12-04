<?php

declare(strict_types=1);

use Workshop\Customers\Domain\CustomerDetails;
use Workshop\Customers\Domain\PhoneNumber;
use Workshop\Shared\Domain\InvalidValue;

it('recorta el nombre y trata las notas vacías como ausentes', function () {
    $details = new CustomerDetails('  Juan Pérez  ', notes: "  \n ");

    expect($details->name)->toBe('Juan Pérez')
        ->and($details->notes)->toBeNull();
});

it('exige el nombre', function (string $name) {
    new CustomerDetails($name);
})->throws(InvalidValue::class, 'Falta el nombre.')->with(['', '   ']);

it('cuenta la longitud en caracteres, no en bytes', function () {
    expect((new CustomerDetails(str_repeat('ñ', 150)))->name)->toHaveLength(150)
        ->and(fn () => new CustomerDetails(str_repeat('ñ', 151)))
        ->toThrow(InvalidValue::class, 'Máximo 150 caracteres en el nombre.');
});

it('manda WhatsApp al número de WhatsApp, o al teléfono si no hay', function (?string $whatsapp, string $expected) {
    $details = new CustomerDetails(
        'Juan',
        phone: PhoneNumber::fromString('2221111111'),
        whatsapp: PhoneNumber::fromNullable($whatsapp),
    );

    expect($details->whatsappContact()?->toString())->toBe($expected);
})->with([
    'con WhatsApp' => ['2229999999', '2229999999'],
    'sin WhatsApp' => [null, '2221111111'],
]);

it('no tiene contacto de WhatsApp si no hay ningún teléfono', function () {
    expect((new CustomerDetails('Juan'))->whatsappContact())->toBeNull();
});
