<?php

declare(strict_types=1);

namespace Workshop\Customers\Application\Queries;

/** Campos por los que se puede ordenar el listado de vehículos (`sort`). */
enum VehicleSortField: string
{
    case Make = 'make';
    case Year = 'year';
    case CreatedAt = 'createdAt';
}
