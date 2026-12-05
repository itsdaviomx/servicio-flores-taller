<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Domain;

use Workshop\Shared\Domain\InvalidValue;

/** Folio que asigna el servidor: ORD-2026-0001, consecutivo por año. */
final readonly class WorkOrderNumber
{
    private function __construct(private string $value) {}

    public static function forSequence(int $year, int $sequence): self
    {
        return new self(sprintf('ORD-%04d-%04d', $year, $sequence));
    }

    public static function fromString(string $value): self
    {
        if (preg_match('/^ORD-\d{4}-\d{4,}$/', $value) !== 1) {
            throw InvalidValue::because(sprintf('"%s" no es un folio de orden.', $value));
        }

        return new self($value);
    }

    public function toString(): string
    {
        return $this->value;
    }
}
