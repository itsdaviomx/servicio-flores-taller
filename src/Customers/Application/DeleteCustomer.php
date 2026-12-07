<?php

declare(strict_types=1);

namespace Workshop\Customers\Application;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\CustomerNotFound;
use Workshop\Customers\Domain\CustomerRepository;
use Workshop\Customers\Domain\VehicleRepository;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\AuditEntry;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\TransactionRunner;

/**
 * Baja lógica de un cliente junto con sus vehículos, en una transacción.
 * El historial se conserva. (Cuando exista el módulo de órdenes, la baja se
 * bloqueará si hay órdenes abiertas.)
 */
final readonly class DeleteCustomer
{
    public function __construct(
        private CustomerRepository $customers,
        private VehicleRepository $vehicles,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    public function handle(CustomerId $id): void
    {
        $customer = $this->customers->find($id) ?? throw CustomerNotFound::withId($id);

        $this->transaction->run(function () use ($id, $customer): void {
            $this->vehicles->deleteAllOwnedBy($id);
            $this->customers->delete($id);
            $this->audit->record(new AuditEntry(AuditEntity::Customer, $id->toString(), AuditAction::Deleted, subject: $customer->details()->name));
        });
    }
}
