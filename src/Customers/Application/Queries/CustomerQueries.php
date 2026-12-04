<?php

declare(strict_types=1);

namespace Workshop\Customers\Application\Queries;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Shared\Application\Page;

/**
 * Puerto de lectura. Los listados no pasan por las entidades: no hay
 * reglas que proteger al leer, y así se evita mapear de más (CQRS ligero).
 */
interface CustomerQueries
{
    /**
     * Busca por nombre, teléfono, WhatsApp, correo o RFC.
     *
     * @return Page<CustomerView>
     */
    public function search(CustomerSearch $search): Page;

    public function find(CustomerId $id, bool $withVehicles = false): ?CustomerView;
}
