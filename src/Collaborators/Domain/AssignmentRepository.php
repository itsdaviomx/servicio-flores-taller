<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Domain;

use Workshop\WorkOrders\Domain\WorkOrderId;

/** Puerto de salida: dónde viven las asignaciones. */
interface AssignmentRepository
{
    public function find(AssignmentId $id): ?Assignment;

    /** La asignación abierta que tiene el carro de la orden fuera del taller, si hay. */
    public function offsiteFor(WorkOrderId $orderId): ?Assignment;

    /** Asignaciones abiertas del colaborador. */
    public function countOpenFor(CollaboratorId $collaboratorId): int;

    /** Alta o cambio; un cambio solo se guarda si la versión sigue siendo la leída. */
    public function save(Assignment $assignment): void;
}
