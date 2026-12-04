<?php

declare(strict_types=1);

namespace Workshop\Shared\Domain;

use DateTimeInterface;

/**
 * Fecha sin hora ni zona (AAAA-MM-DD): fecha de una cotización, vigencia,
 * entrega prometida. Se compara como texto porque el formato es fijo.
 */
final readonly class CalendarDate
{
    private function __construct(private string $value) {}

    public static function fromString(string $value): self
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match) !== 1
            || ! checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            throw InvalidValue::because(sprintf('"%s" no es una fecha válida: usa AAAA-MM-DD.', $value));
        }

        return new self($value);
    }

    public static function fromDateTime(DateTimeInterface $moment): self
    {
        return new self($moment->format('Y-m-d'));
    }

    public function year(): int
    {
        return (int) substr($this->value, 0, 4);
    }

    public function isBefore(self $other): bool
    {
        return $this->value < $other->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function toString(): string
    {
        return $this->value;
    }
}
