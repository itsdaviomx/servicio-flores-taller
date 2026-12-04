<?php

declare(strict_types=1);

namespace Workshop\Customers\Application;

use Workshop\Customers\Domain\Customer;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\CustomerRepository;
use Workshop\Customers\Domain\RecordWasDeleted;

/**
 * Alta o reemplazo con ID generado por el cliente (PUT). Repetir la misma
 * petición deja el mismo resultado: es la base de la sincronización offline.
 */
final readonly class PutCustomer
{
    public function __construct(private CustomerRepository $customers) {}

    /** @return bool true si se creó, false si se reemplazó */
    public function handle(CustomerId $id, CustomerInput $input): bool
    {
        $details = $input->toDetails();
        $customer = $this->customers->find($id);

        if ($customer === null) {
            if ($this->customers->wasDeleted($id)) {
                throw RecordWasDeleted::customer($id);
            }

            $this->customers->save(Customer::register($id, $details));

            return true;
        }

        $customer->changeDetails($details);
        $this->customers->save($customer);

        return false;
    }
}
