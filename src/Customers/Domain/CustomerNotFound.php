<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

use Workshop\Shared\Domain\NotFound;

final class CustomerNotFound extends NotFound
{
    public static function withId(CustomerId $id): self
    {
        return new self(sprintf('No existe el cliente %s.', $id->toString()));
    }

    public function errorCode(): string
    {
        return 'CUSTOMER_NOT_FOUND';
    }
}
