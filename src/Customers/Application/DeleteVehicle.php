<?php

declare(strict_types=1);

namespace Workshop\Customers\Application;

use Workshop\Customers\Domain\Vehicle;
use Workshop\Customers\Domain\VehicleConflict;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Customers\Domain\VehicleNotFound;
use Workshop\Customers\Domain\VehicleRepository;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\AuditEntry;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\TransactionRunner;

/**
 * Baja lógica de un vehículo. Con órdenes abiertas no se da de baja: el
 * carro está en el taller.
 */
final readonly class DeleteVehicle
{
    public function __construct(
        private VehicleRepository $vehicles,
        private OpenWorkOrders $openOrders,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    public function handle(VehicleId $id): void
    {
        $vehicle = $this->vehicles->find($id) ?? throw VehicleNotFound::withId($id);
        $open = $this->openOrders->countForVehicle($id);

        if ($open > 0) {
            throw VehicleConflict::hasOpenWorkOrders($open);
        }

        $this->transaction->run(function () use ($id, $vehicle): void {
            $this->vehicles->delete($id);
            $this->audit->record(new AuditEntry(AuditEntity::Vehicle, $id->toString(), AuditAction::Deleted, subject: self::describe($vehicle)));
        });
    }

    /** "Nissan Versa 2019 · ABC-123" */
    private static function describe(Vehicle $vehicle): string
    {
        $details = $vehicle->details();
        $name = trim(sprintf('%s %s %s', $details->make, $details->model, $details->year ?? ''));

        return $details->plate === null ? $name : sprintf('%s · %s', $name, $details->plate->toString());
    }
}
