<?php

declare(strict_types=1);

use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\TaxRate;

it('separa base e IVA de un importe con IVA incluido', function (string $total, string $base, string $tax) {
    $split = TaxRate::fromString('0.16')->split(Money::fromDecimal($total));

    expect($split->base->toDecimal())->toBe($base)
        ->and($split->tax->toDecimal())->toBe($tax)
        // Nunca se pierde ni se gana un centavo.
        ->and($split->base->add($split->tax)->toDecimal())->toBe(Money::fromDecimal($total)->toDecimal());
})->with([
    'exacto' => ['116.00', '100.00', '16.00'],
    'redondea la base hacia arriba' => ['100.00', '86.21', '13.79'],
    'redondea la base hacia abajo' => ['10.00', '8.62', '1.38'],
    'un peso' => ['1.00', '0.86', '0.14'],
    'un centavo' => ['0.01', '0.01', '0.00'],
    'cero' => ['0.00', '0.00', '0.00'],
    'grande' => ['99999999.99', '86206896.54', '13793103.45'],
    'negativo' => ['-116.00', '-100.00', '-16.00'],
]);

it('admite otras tasas', function () {
    expect(TaxRate::fromString('0.08')->split(Money::fromDecimal('108.00'))->base->toDecimal())->toBe('100.00')
        ->and(TaxRate::fromString('0')->split(Money::fromDecimal('50.00'))->tax->toDecimal())->toBe('0.00')
        ->and(TaxRate::fromString('0.16')->toString())->toBe('0.16')
        ->and(TaxRate::fromString('0.0800')->toString())->toBe('0.08')
        ->and(TaxRate::fromString('1')->toString())->toBe('1')
        ->and(TaxRate::fromString('0')->toString())->toBe('0');
});

it('rechaza tasas fuera de 0 a 1 o mal escritas', function (string $rate) {
    TaxRate::fromString($rate);
})->throws(InvalidValue::class)->with(['16', '0,16', '.16', '1.5', '-0.16', '0.16%', '', '0.00001']);
