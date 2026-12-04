<?php

declare(strict_types=1);

namespace Workshop\Customers\Application\Queries;

use Workshop\Customers\Domain\VehicleId;
use Workshop\Shared\Application\Page;

/** Puerto de lectura de vehículos. */
interface VehicleQueries
{
    /**
     * Busca por placas, VIN, marca, modelo o clave de pintura.
     *
     * @return Page<VehicleView>
     */
    public function search(VehicleSearch $search): Page;

    public function find(VehicleId $id): ?VehicleView;
}
