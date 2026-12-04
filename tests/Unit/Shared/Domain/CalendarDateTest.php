<?php

declare(strict_types=1);

use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;

it('lee fechas AAAA-MM-DD y conoce su año', function () {
    $date = CalendarDate::fromString('2026-02-28');

    expect($date->toString())->toBe('2026-02-28')
        ->and($date->year())->toBe(2026);
});

it('rechaza formatos distintos y fechas que no existen', function (string $value) {
    expect(fn () => CalendarDate::fromString($value))
        ->toThrow(InvalidValue::class, sprintf('"%s" no es una fecha válida: usa AAAA-MM-DD.', $value));
})->with(['04/12/2026', '2026-2-28', '2026-02-30', '2025-02-29', '2026-13-01', '', ' 2026-02-28']);

it('acepta el 29 de febrero de un año bisiesto', function () {
    expect(CalendarDate::fromString('2028-02-29')->toString())->toBe('2028-02-29');
});

it('compara fechas', function () {
    $first = CalendarDate::fromString('2026-12-04');
    $later = CalendarDate::fromString('2027-01-01');

    expect($first->isBefore($later))->toBeTrue()
        ->and($later->isBefore($first))->toBeFalse()
        ->and($first->isBefore($first))->toBeFalse()
        ->and($first->equals(CalendarDate::fromString('2026-12-04')))->toBeTrue();
});

it('toma solo la fecha de un momento, en su propia zona', function () {
    $moment = new DateTimeImmutable('2026-12-04 23:30:00', new DateTimeZone('America/Mexico_City'));

    expect(CalendarDate::fromDateTime($moment)->toString())->toBe('2026-12-04');
});
