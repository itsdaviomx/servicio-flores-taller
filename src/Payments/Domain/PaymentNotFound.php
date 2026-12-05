<?php

declare(strict_types=1);

namespace Workshop\Payments\Domain;

use Workshop\Shared\Domain\NotFound;

final class PaymentNotFound extends NotFound
{
    public static function withId(PaymentId $id): self
    {
        return new self(sprintf('No existe el pago %s.', $id->toString()));
    }

    public function errorCode(): string
    {
        return 'PAYMENT_NOT_FOUND';
    }
}
