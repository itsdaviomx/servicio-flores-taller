<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Domain;

use Workshop\Shared\Domain\InvalidState;

/** El colaborador no admite la operación. HTTP 409. */
final class CollaboratorConflict extends InvalidState
{
    private function __construct(string $message, private readonly string $stableCode)
    {
        parent::__construct($message);
    }

    /** Darlo de baja dejaría trabajos (y quizá un carro) sin a quién reclamar. */
    public static function hasOpenAssignments(int $count): self
    {
        return new self(sprintf(
            $count === 1
                ? 'Tiene %d trabajo abierto: termínalo o cancélalo antes de darlo de baja, o márcalo como inactivo.'
                : 'Tiene %d trabajos abiertos: termínalos o cancélalos antes de darlo de baja, o márcalo como inactivo.',
            $count,
        ), 'COLLABORATOR_HAS_OPEN_ASSIGNMENTS');
    }

    public function errorCode(): string
    {
        return $this->stableCode;
    }
}
