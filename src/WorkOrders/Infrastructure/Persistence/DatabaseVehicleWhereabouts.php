<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Persistence;

use Illuminate\Database\ConnectionInterface;
use Workshop\WorkOrders\Application\VehicleWhereabouts;
use Workshop\WorkOrders\Domain\WorkOrderId;

/**
 * Lectura plana de `assignments` y `collaborators` (como la de `payments`
 * para el saldo): órdenes no depende del código de colaboradores.
 */
final readonly class DatabaseVehicleWhereabouts implements VehicleWhereabouts
{
    public function __construct(private ConnectionInterface $connection) {}

    public function collaboratorHolding(WorkOrderId $id): ?string
    {
        $holder = $this->connection->table('assignments')
            ->join('collaborators', 'collaborators.id', '=', 'assignments.collaborator_id')
            ->where('assignments.work_order_id', $id->toString())
            ->where('assignments.status', 'open')
            ->where('assignments.vehicle_location', 'collaborator')
            ->orderByDesc('assignments.sent_on')
            ->first(['collaborators.contact_name', 'collaborators.workshop_name']);

        if ($holder === null) {
            return null;
        }

        $contact = is_string($holder->contact_name ?? null) ? $holder->contact_name : '';
        $workshop = is_string($holder->workshop_name ?? null) ? $holder->workshop_name : null;

        return $workshop === null ? $contact : sprintf('%s (%s)', $workshop, $contact);
    }
}
