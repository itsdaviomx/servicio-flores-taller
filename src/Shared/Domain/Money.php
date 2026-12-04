<?php

declare(strict_types=1);

namespace Workshop\Shared\Domain;

/**
 * Importe en pesos. Internamente en centavos (entero) para no arrastrar
 * errores de punto flotante; hacia fuera, siempre como string decimal.
 */
final readonly class Money
{
    private function __construct(private int $cents) {}

    public static function zero(): self
    {
        return new self(0);
    }

    public static function fromCents(int $cents): self
    {
        return new self($cents);
    }

    public static function fromDecimal(string $amount): self
    {
        if (preg_match('/^(-)?(\d{1,10})(?:\.(\d{1,2}))?$/', $amount, $match) !== 1) {
            throw InvalidValue::money($amount);
        }

        $cents = (int) $match[2] * 100 + (int) str_pad($match[3] ?? '0', 2, '0');

        return new self($match[1] === '-' ? -$cents : $cents);
    }

    public function add(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    public function subtract(self $other): self
    {
        return new self($this->cents - $other->cents);
    }

    /** Redondea al centavo, alejándose de cero en el medio centavo. */
    public function multiply(Quantity $quantity): self
    {
        $product = $this->cents * $quantity->hundredths();
        $rounded = intdiv(abs($product) + 50, 100);

        return new self($product < 0 ? -$rounded : $rounded);
    }

    public function isNegative(): bool
    {
        return $this->cents < 0;
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    public function greaterThan(self $other): bool
    {
        return $this->cents > $other->cents;
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }

    public function cents(): int
    {
        return $this->cents;
    }

    public function toDecimal(): string
    {
        $absolute = abs($this->cents);

        return sprintf('%s%d.%02d', $this->cents < 0 ? '-' : '', intdiv($absolute, 100), $absolute % 100);
    }
}
