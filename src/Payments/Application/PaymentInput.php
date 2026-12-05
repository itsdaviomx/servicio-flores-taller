<?php

declare(strict_types=1);

namespace Workshop\Payments\Application;

/** Alta de un pago: el monto (que ya no cambia) y lo demás. */
final readonly class PaymentInput
{
    public function __construct(
        public ?string $amount = null,
        public PaymentDetailsInput $details = new PaymentDetailsInput,
    ) {}
}
