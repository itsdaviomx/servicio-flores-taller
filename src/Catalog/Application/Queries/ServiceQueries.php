<?php

declare(strict_types=1);

namespace Workshop\Catalog\Application\Queries;

use Workshop\Catalog\Domain\ServiceId;
use Workshop\Shared\Application\Page;

/** Puerto de lectura del catálogo (CQRS ligero, como en Customers). */
interface ServiceQueries
{
    /**
     * Busca por nombre o categoría; opcionalmente solo activos o inactivos.
     *
     * @return Page<ServiceView>
     */
    public function search(ServiceSearch $search): Page;

    public function find(ServiceId $id): ?ServiceView;
}
