<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application;

use Workshop\Collaborators\Domain\Assignment;
use Workshop\Collaborators\Domain\CollaboratorRepository;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\AuditEntry;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\AuditValue;

/**
 * Qué anota la bitácora de un trabajo con un colaborador: lo acordado
 * (con quién, qué y en cuánto). Con el nombre del colaborador, no su id.
 */
final readonly class AssignmentAudit
{
    public function __construct(
        private CollaboratorRepository $collaborators,
        private AuditTrail $trail,
    ) {}

    /** @return array<string, string|null> */
    public function snapshot(Assignment $assignment): array
    {
        $details = $assignment->details();

        return [
            'collaborator' => $this->collaborators->find($details->collaboratorId)?->displayName(),
            'scope' => $details->scope,
            'agreedCost' => AuditValue::money($details->agreedCost),
        ];
    }

    /** @param  list<AuditChange>  $changes */
    public function record(Assignment $assignment, AuditAction $action, array $changes): void
    {
        $this->trail->record(new AuditEntry(
            AuditEntity::Assignment,
            $assignment->id()->toString(),
            $action,
            $changes,
            subject: $this->snapshot($assignment)['collaborator'],
            workOrderId: $assignment->workOrderId()->toString(),
        ));
    }
}
