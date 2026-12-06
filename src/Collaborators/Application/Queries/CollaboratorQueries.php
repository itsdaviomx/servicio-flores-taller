<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application\Queries;

use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Shared\Application\Page;

/** Puerto de lectura de colaboradores. */
interface CollaboratorQueries
{
    /**
     * Busca por nombre del maestro o del taller y por teléfono.
     *
     * @return Page<CollaboratorView>
     */
    public function search(CollaboratorSearch $search): Page;

    public function find(CollaboratorId $id): ?CollaboratorView;
}
