<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application;

use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\CollaboratorNotFound;
use Workshop\Collaborators\Domain\CollaboratorRepository;

/**
 * Actualización parcial (PATCH, JSON Merge Patch). El resultado se valida
 * completo, con las mismas reglas que un alta. Desactivarlo no toca los
 * trabajos que ya tiene.
 */
final readonly class PatchCollaborator
{
    public function __construct(private CollaboratorRepository $collaborators) {}

    /** @param  array<string, mixed>  $changes */
    public function handle(CollaboratorId $id, array $changes): void
    {
        $collaborator = $this->collaborators->find($id) ?? throw CollaboratorNotFound::withId($id);

        $input = CollaboratorInput::fromCollaborator($collaborator)->withChanges($changes);
        $collaborator->changeDetails($input->toDetails());

        if ($input->active) {
            $collaborator->activate();
        } else {
            $collaborator->deactivate();
        }

        $this->collaborators->save($collaborator);
    }
}
