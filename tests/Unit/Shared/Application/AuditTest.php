<?php

declare(strict_types=1);

use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditValue;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Quantity;

describe('AuditChange', function () {
    it('compara dos fotos campo por campo, en el orden de los campos', function () {
        $changes = AuditChange::between(
            ['amount' => '100.00', 'method' => 'cash', 'notes' => null],
            ['amount' => '100.00', 'method' => 'card', 'notes' => 'Con terminal', 'invoiced' => 'true'],
        );

        expect($changes)->toEqual([
            new AuditChange('method', 'cash', 'card'),
            new AuditChange('notes', null, 'Con terminal'),
            new AuditChange('invoiced', null, 'true'),
        ]);
    });

    it('al dar de alta anota solo lo que tiene valor; al dar de baja, lo que tenía', function () {
        expect(AuditChange::initial(['scope' => 'Pintar', 'agreedCost' => null]))->toEqual([new AuditChange('scope', null, 'Pintar')])
            ->and(AuditChange::final(['kind' => 'intake']))->toEqual([new AuditChange('kind', 'intake', null)])
            ->and(AuditChange::between(['a' => 'x'], ['a' => 'x']))->toBe([]);
    });
});

describe('AuditValue', function () {
    it('escribe dinero en decimal, fechas ISO y sí/no como true/false', function () {
        expect(AuditValue::money(Money::fromDecimal('1500')))->toBe('1500.00')
            ->and(AuditValue::money(null))->toBeNull()
            ->and(AuditValue::date(CalendarDate::fromString('2026-12-06')))->toBe('2026-12-06')
            ->and(AuditValue::flag(true))->toBe('true')
            ->and(AuditValue::flag(false))->toBe('false');
    });

    it('escribe cada partida en un renglón legible, sin pasar por float', function () {
        expect(AuditValue::line(Quantity::fromDecimal('2'), 'Pintar cofre', Money::fromDecimal('3000')))->toBe('2 × Pintar cofre: $3,000.00')
            ->and(AuditValue::line(Quantity::fromDecimal('1.5'), 'Pulido', Money::fromDecimal('1234567.89')))->toBe('1.5 × Pulido: $1,234,567.89')
            ->and(AuditValue::pesos(Money::fromCents(-5)))->toBe('-$0.05')
            ->and(AuditValue::lines(['a', 'b']))->toBe("a\nb")
            ->and(AuditValue::lines([]))->toBeNull();
    });
});
