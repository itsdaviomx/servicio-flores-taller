<?php

declare(strict_types=1);

namespace Workshop\Shared\Domain;

/**
 * Cantidad de una partida (1, 2, 1.5…). Se guarda en centésimas para operar
 * con enteros, igual que DECIMAL(8,2) en la base.
 */
final readonly class Quantity
{
    private const MAX_HUNDREDTHS = 99_999_999;

    private function __construct(private int $hundredths) {}

    public static function fromDecimal(string $value): self
    {
        if (preg_match('/^(\d{1,6})(?:\.(\d{1,2}))?$/', $value, $match) !== 1) {
            throw InvalidValue::quantity($value);
        }

        $hundredths = (int) $match[1] * 100 + (int) str_pad($match[2] ?? '0', 2, '0');

        if ($hundredths === 0 || $hundredths > self::MAX_HUNDREDTHS) {
            throw InvalidValue::quantity($value);
        }

        return new self($hundredths);
    }

    public static function one(): self
    {
        return new self(100);
    }

    public function hundredths(): int
    {
        return $this->hundredths;
    }

    public function toDecimal(): string
    {
        return sprintf('%d.%02d', intdiv($this->hundredths, 100), $this->hundredths % 100);
    }
}
