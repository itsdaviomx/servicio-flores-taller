<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Persistence;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use LogicException;
use stdClass;
use Workshop\Shared\Domain\Money;

/**
 * Una fila de una lectura plana, con tipos. MySQL y SQLite devuelven los
 * mismos datos con tipos distintos (texto, entero, flotante); aquí se
 * normalizan, y una columna que no viene como se espera es un error.
 */
final readonly class Row
{
    public function __construct(private stdClass $row) {}

    public function string(string $column): string
    {
        $value = $this->row->{$column} ?? null;

        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : throw self::missing($column);
    }

    public function nullableString(string $column): ?string
    {
        return ($this->row->{$column} ?? null) === null ? null : $this->string($column);
    }

    public function int(string $column): int
    {
        $value = $this->row->{$column} ?? null;

        return is_numeric($value) ? (int) $value : throw self::missing($column);
    }

    public function nullableInt(string $column): ?int
    {
        return ($this->row->{$column} ?? null) === null ? null : $this->int($column);
    }

    public function bool(string $column): bool
    {
        return in_array($this->row->{$column} ?? null, [true, 1, '1'], true);
    }

    /** Importe con dos decimales; SQLite puede devolverlo como número. */
    public function money(string $column): string
    {
        $value = $this->row->{$column} ?? null;

        return match (true) {
            is_string($value) => Money::fromDecimal($value)->toDecimal(),
            is_int($value), is_float($value) => Money::fromCents((int) round($value * 100))->toDecimal(),
            default => throw self::missing($column),
        };
    }

    /** Cantidad con dos decimales, como la guarda la base. */
    public function quantity(string $column): string
    {
        $value = $this->row->{$column} ?? null;

        return is_string($value) ? $value : (is_numeric($value) ? number_format((float) $value, 2, '.', '') : throw self::missing($column));
    }

    /** Fecha con hora; la base guarda en UTC. */
    public function moment(string $column): DateTimeImmutable
    {
        return $this->nullableMoment($column) ?? throw self::missing($column);
    }

    public function nullableMoment(string $column): ?DateTimeImmutable
    {
        $value = $this->row->{$column} ?? null;

        return is_string($value) ? CarbonImmutable::parse($value, 'UTC')->toDateTimeImmutable() : null;
    }

    private static function missing(string $column): LogicException
    {
        return new LogicException(sprintf('La columna %s no vino como se esperaba.', $column));
    }
}
