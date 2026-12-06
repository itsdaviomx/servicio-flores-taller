<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Domain;

/**
 * Maestro o taller externo al que se le manda parte de un trabajo. No entra
 * al sistema. Uno inactivo sigue en el historial de sus asignaciones, pero
 * ya no se le mandan trabajos nuevos.
 */
final class Collaborator
{
    private function __construct(
        private readonly CollaboratorId $id,
        private CollaboratorDetails $details,
        private bool $active,
    ) {}

    /** Alta: un colaborador nuevo ya puede recibir trabajos. */
    public static function register(CollaboratorId $id, CollaboratorDetails $details): self
    {
        return new self($id, $details, true);
    }

    /** Reconstruye un colaborador ya guardado (lo usa el repositorio). */
    public static function restore(CollaboratorId $id, CollaboratorDetails $details, bool $active): self
    {
        return new self($id, $details, $active);
    }

    public function changeDetails(CollaboratorDetails $details): void
    {
        $this->details = $details;
    }

    public function activate(): void
    {
        $this->active = true;
    }

    /** Ya no recibe trabajos nuevos; los que tiene siguen su curso. */
    public function deactivate(): void
    {
        $this->active = false;
    }

    public function id(): CollaboratorId
    {
        return $this->id;
    }

    public function details(): CollaboratorDetails
    {
        return $this->details;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    /** Cómo se le nombra en una lista: el taller y el maestro, o solo el maestro. */
    public function displayName(): string
    {
        return $this->details->workshopName === null
            ? $this->details->contactName
            : sprintf('%s (%s)', $this->details->workshopName, $this->details->contactName);
    }
}
