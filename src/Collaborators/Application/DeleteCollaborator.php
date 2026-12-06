<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application;

use Workshop\Collaborators\Domain\AssignmentRepository;
use Workshop\Collaborators\Domain\CollaboratorConflict;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\CollaboratorNotFound;
use Workshop\Collaborators\Domain\CollaboratorRepository;

/**
 * Baja lógica. Sus asignaciones pasadas lo siguen nombrando; con trabajos
 * abiertos no se da de baja (podría tener un carro): se marca inactivo.
 */
final readonly class DeleteCollaborator
{
    public function __construct(
        private CollaboratorRepository $collaborators,
        private AssignmentRepository $assignments,
    ) {}

    public function handle(CollaboratorId $id): void
    {
        if ($this->collaborators->find($id) === null) {
            throw CollaboratorNotFound::withId($id);
        }

        $open = $this->assignments->countOpenFor($id);

        if ($open > 0) {
            throw CollaboratorConflict::hasOpenAssignments($open);
        }

        $this->collaborators->delete($id);
    }
}
