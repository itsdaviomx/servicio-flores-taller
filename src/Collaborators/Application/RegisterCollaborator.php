<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application;

use Workshop\Collaborators\Domain\Collaborator;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\CollaboratorRepository;
use Workshop\Shared\Application\IdGenerator;

/** Alta de un colaborador con ID asignado por el servidor (POST). */
final readonly class RegisterCollaborator
{
    public function __construct(
        private CollaboratorRepository $collaborators,
        private IdGenerator $ids,
    ) {}

    public function handle(CollaboratorInput $input): CollaboratorId
    {
        $collaborator = Collaborator::register(CollaboratorId::fromString($this->ids->next()), $input->toDetails());

        if (! $input->active) {
            $collaborator->deactivate();
        }

        $this->collaborators->save($collaborator);

        return $collaborator->id();
    }
}
