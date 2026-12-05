<?php

declare(strict_types=1);

namespace Workshop\Shared\Domain;

/**
 * Tasa de IVA ("0.16"), en diezmilésimos para no usar flotantes. Los precios
 * se capturan con IVA incluido; el desglose solo se calcula donde se
 * necesita (export para la contadora):
 *
 *   base = round(total / (1 + tasa), 2)   ·   iva = total − base
 *
 * así base + IVA siempre suman exactamente el total.
 */
final readonly class TaxRate
{
    private const SCALE = 10_000;

    private function __construct(private int $tenThousandths) {}

    /** Entre "0" y "1", con hasta 4 decimales: "0.16", "0.08", "0". */
    public static function fromString(string $rate): self
    {
        if (preg_match('/^([01])(?:\.(\d{1,4}))?$/', $rate, $match) !== 1) {
            throw InvalidValue::because(sprintf('"%s" no es una tasa de IVA válida: usa un decimal entre 0 y 1, como 0.16.', $rate));
        }

        $value = (int) $match[1] * self::SCALE + (int) str_pad($match[2] ?? '0', 4, '0');

        if ($value > self::SCALE) {
            throw InvalidValue::because(sprintf('"%s" no es una tasa de IVA válida: no puede pasar de 1.', $rate));
        }

        return new self($value);
    }

    /** Separa un importe con IVA incluido en base e IVA. */
    public function split(Money $total): VatBreakdown
    {
        $cents = $total->cents();
        $divisor = self::SCALE + $this->tenThousandths;
        // round(|cents| / (1 + tasa)) con medio centavo hacia arriba, en enteros.
        $base = intdiv(2 * abs($cents) * self::SCALE + $divisor, 2 * $divisor);
        $base = $cents < 0 ? -$base : $base;

        return new VatBreakdown(Money::fromCents($base), Money::fromCents($cents - $base));
    }

    /** "0.16" */
    public function toString(): string
    {
        return rtrim(rtrim(sprintf('%d.%04d', intdiv($this->tenThousandths, self::SCALE), $this->tenThousandths % self::SCALE), '0'), '.');
    }
}
