<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application;

use Workshop\Collaborators\Domain\AssignmentConflict;
use Workshop\Collaborators\Domain\AssignmentId;
use Workshop\Collaborators\Domain\AssignmentRepository;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\CollaboratorRepository;
use Workshop\Shared\Domain\InvalidValue;

/**
 * Reglas que cruzan asignaciones y colaboradores: a quién se le puede
 * mandar trabajo, y que el carro esté en un solo lugar.
 */
final readonly class AssignmentGuards
{
    public function __construct(
        private CollaboratorRepository $collaborators,
        private AssignmentRepository $assignments,
    ) {}

    /** Error del campo `collaboratorId` si no existe o está inactivo. */
    public function ensureAssignable(CollaboratorId $id): void
    {
        $collaborator = $this->collaborators->find($id)
            ?? throw InvalidValue::because('Ese colaborador no existe o fue dado de baja.');

        if (! $collaborator->isActive()) {
            throw InvalidValue::because(sprintf('%s está inactivo: actívalo para mandarle trabajos.', $collaborator->displayName()));
        }
    }

    /** El carro de la orden no está ya con otro maestro (salvo en $except). */
    public function ensureVehicleInShop(AssignableOrder $order, ?AssignmentId $except = null): void
    {
        $out = $this->assignments->offsiteFor($order->id);

        if ($out === null || ($except !== null && $out->id()->equals($except))) {
            return;
        }

        $holder = $this->collaborators->find($out->details()->collaboratorId);

        throw AssignmentConflict::vehicleAlreadyOut($order->number, $holder?->displayName() ?? 'otro colaborador');
    }
}
