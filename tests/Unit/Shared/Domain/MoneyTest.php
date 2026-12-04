<?php

declare(strict_types=1);

use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Quantity;

it('lee importes decimales y los devuelve con dos decimales', function (string $input, string $expected) {
    expect(Money::fromDecimal($input)->toDecimal())->toBe($expected);
})->with([
    ['1250', '1250.00'],
    ['1250.5', '1250.50'],
    ['0.05', '0.05'],
    ['-30.10', '-30.10'],
    ['9999999999.99', '9999999999.99'],
]);

it('rechaza importes con formato inválido', function (string $input) {
    Money::fromDecimal($input);
})->throws(InvalidValue::class)->with(['', 'abc', '1.234', '1,000.00', '12345678901', '+5', '.50']);

it('suma y resta sin errores de punto flotante', function () {
    $total = Money::fromDecimal('0.10')->add(Money::fromDecimal('0.20'));

    expect($total->toDecimal())->toBe('0.30')
        ->and($total->subtract(Money::fromDecimal('0.50'))->toDecimal())->toBe('-0.20');
});

it('multiplica por una cantidad y redondea al centavo', function (string $price, string $quantity, string $expected) {
    expect(Money::fromDecimal($price)->multiply(Quantity::fromDecimal($quantity))->toDecimal())->toBe($expected);
})->with([
    ['850.00', '2', '1700.00'],
    ['100.00', '1.5', '150.00'],
    ['0.33', '1.5', '0.50'],
    ['0.01', '0.5', '0.01'],
    ['-0.01', '0.5', '-0.01'],
]);

it('compara importes por valor', function () {
    $a = Money::fromDecimal('100');

    expect($a->equals(Money::fromCents(10000)))->toBeTrue()
        ->and($a->greaterThan(Money::zero()))->toBeTrue()
        ->and(Money::zero()->isZero())->toBeTrue()
        ->and(Money::fromDecimal('-1')->isNegative())->toBeTrue();
});

it('no acepta cantidades en cero, negativas ni con más de dos decimales', function (string $input) {
    Quantity::fromDecimal($input);
})->throws(InvalidValue::class)->with(['0', '0.00', '-1', '1.555', '1234567']);
