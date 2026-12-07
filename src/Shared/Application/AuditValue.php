<?php

declare(strict_types=1);

namespace Workshop\Shared\Application;

use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Quantity;

/**
 * Cómo se escribe cada tipo de valor en la bitácora: dinero en decimal
 * ("1500.00"), fechas ISO, sí/no como "true"/"false". La pantalla les da
 * formato. Las partidas van como texto legible, un renglón cada una.
 */
final class AuditValue
{
    public static function money(?Money $amount): ?string
    {
        return $amount?->toDecimal();
    }

    public static function date(?CalendarDate $date): ?string
    {
        return $date?->toString();
    }

    public static function flag(bool $value): string
    {
        return $value ? 'true' : 'false';
    }

    /** "2 × Pintar cofre: $3,000.00" */
    public static function line(Quantity $quantity, string $description, Money $amount): string
    {
        $quantity = rtrim(rtrim($quantity->toDecimal(), '0'), '.');

        return sprintf('%s × %s: %s', $quantity, $description, self::pesos($amount));
    }

    /**
     * Las partidas, una por renglón; null si no hay ninguna.
     *
     * @param  list<string>  $lines
     */
    public static function lines(array $lines): ?string
    {
        return $lines === [] ? null : implode("\n", $lines);
    }

    /** "$1,500.00", sin pasar por float. */
    public static function pesos(Money $amount): string
    {
        $cents = abs($amount->cents());

        return sprintf('%s$%s.%02d', $amount->isNegative() ? '-' : '', number_format(intdiv($cents, 100)), $cents % 100);
    }
}
