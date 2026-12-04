<?php

declare(strict_types=1);

namespace Workshop\Customers\Application;

use Workshop\Customers\Domain\Customer;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\CustomerRepository;
use Workshop\Shared\Application\IdGenerator;

/** Alta de un cliente con ID asignado por el servidor (POST). */
final readonly class RegisterCustomer
{
    public function __construct(
        private CustomerRepository $customers,
        private IdGenerator $ids,
    ) {}

    public function handle(CustomerInput $input): CustomerId
    {
        $customer = Customer::register(CustomerId::fromString($this->ids->next()), $input->toDetails());

        $this->customers->save($customer);

        return $customer->id();
    }
}
