<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Customers\Domain\Customer;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\CustomerRepository;

/**
 * Doble del puerto para probar casos de uso sin base de datos. Guarda
 * copias, igual que una base real: modificar la entidad sin llamar a
 * save() no cambia lo guardado.
 */
final class InMemoryCustomerRepository implements CustomerRepository
{
    /** @var array<string, Customer> */
    private array $active = [];

    /** @var array<string, Customer> */
    private array $deleted = [];

    public function find(CustomerId $id): ?Customer
    {
        $customer = $this->active[$id->toString()] ?? null;

        return $customer === null ? null : clone $customer;
    }

    public function exists(CustomerId $id): bool
    {
        return isset($this->active[$id->toString()]);
    }

    public function wasDeleted(CustomerId $id): bool
    {
        return isset($this->deleted[$id->toString()]);
    }

    public function save(Customer $customer): void
    {
        $this->active[$customer->id()->toString()] = clone $customer;
    }

    public function delete(CustomerId $id): void
    {
        $key = $id->toString();

        if (isset($this->active[$key])) {
            $this->deleted[$key] = $this->active[$key];
            unset($this->active[$key]);
        }
    }

    /** Lo guardado, sin pasar por find(): para las aserciones. */
    public function stored(string $id): ?Customer
    {
        return $this->active[$id] ?? null;
    }

    public function count(): int
    {
        return count($this->active);
    }
}
