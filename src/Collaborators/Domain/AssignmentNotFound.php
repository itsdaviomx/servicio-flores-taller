<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Domain;

use Workshop\Shared\Domain\NotFound;

final class AssignmentNotFound extends NotFound
{
    public static function withId(AssignmentId $id): self
    {
        return new self(sprintf('No existe la asignación %s.', $id->toString()));
    }

    public function errorCode(): string
    {
        return 'ASSIGNMENT_NOT_FOUND';
    }
}
