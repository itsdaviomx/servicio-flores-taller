<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Domain;

use Workshop\Shared\Domain\NotFound;

final class CollaboratorNotFound extends NotFound
{
    public static function withId(CollaboratorId $id): self
    {
        return new self(sprintf('No existe el colaborador %s.', $id->toString()));
    }

    public function errorCode(): string
    {
        return 'COLLABORATOR_NOT_FOUND';
    }
}
