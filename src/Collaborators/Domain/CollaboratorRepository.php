<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Domain;

/** Puerto de salida: dónde viven los colaboradores. */
interface CollaboratorRepository
{
    /** Colaborador vigente, o null si no existe o fue dado de baja. */
    public function find(CollaboratorId $id): ?Collaborator;

    /** Alta o actualización. */
    public function save(Collaborator $collaborator): void;

    /** Baja lógica: sus asignaciones pasadas lo siguen nombrando. */
    public function delete(CollaboratorId $id): void;
}
