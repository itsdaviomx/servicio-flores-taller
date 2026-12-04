<?php

declare(strict_types=1);

namespace Workshop\Customers\Application;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\CustomerNotFound;
use Workshop\Customers\Domain\CustomerRepository;

/**
 * Actualización parcial (PATCH, JSON Merge Patch). El resultado se valida
 * completo, con las mismas reglas que un alta.
 */
final readonly class PatchCustomer
{
    public function __construct(private CustomerRepository $customers) {}

    /** @param  array<string, mixed>  $changes */
    public function handle(CustomerId $id, array $changes): void
    {
        $customer = $this->customers->find($id) ?? throw CustomerNotFound::withId($id);

        $customer->changeDetails(
            CustomerInput::fromDetails($customer->details())->withChanges($changes)->toDetails(),
        );

        $this->customers->save($customer);
    }
}
