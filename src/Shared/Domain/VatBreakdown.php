<?php

declare(strict_types=1);

namespace Workshop\Shared\Domain;

/** Un importe con IVA incluido, separado: base + IVA = total. */
final readonly class VatBreakdown
{
    public function __construct(
        public Money $base,
        public Money $tax,
    ) {}
}
