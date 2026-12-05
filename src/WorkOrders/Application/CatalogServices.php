<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

use Workshop\Catalog\Domain\ServiceId;

/** Puerto hacia el catálogo: una partida nueva solo referencia servicios vigentes. */
interface CatalogServices
{
    public function exists(ServiceId $id): bool;
}
