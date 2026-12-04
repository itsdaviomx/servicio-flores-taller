<?php

declare(strict_types=1);

namespace Workshop\Customers\Application;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\CustomerRepository;
use Workshop\Shared\Application\InvalidInput;

/** Un vehículo solo puede pertenecer a un cliente activo. */
final class OwnerGuard
{
    public static function ensureExists(CustomerRepository $customers, CustomerId $ownerId): void
    {
        if (! $customers->exists($ownerId)) {
            throw InvalidInput::forField('customerId', 'El cliente no existe o fue dado de baja.');
        }
    }
}
