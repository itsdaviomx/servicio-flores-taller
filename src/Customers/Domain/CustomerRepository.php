<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

/** Puerto de salida: persistencia de clientes. */
interface CustomerRepository
{
    /** Cliente activo, o null si no existe o fue dado de baja. */
    public function find(CustomerId $id): ?Customer;

    public function exists(CustomerId $id): bool;

    /** Existió y fue dado de baja. */
    public function wasDeleted(CustomerId $id): bool;

    /** Alta o actualización. */
    public function save(Customer $customer): void;

    /** Baja lógica: el historial se conserva. */
    public function delete(CustomerId $id): void;
}
