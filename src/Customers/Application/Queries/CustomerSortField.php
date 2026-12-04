<?php

declare(strict_types=1);

namespace Workshop\Customers\Application\Queries;

/** Campos por los que se puede ordenar el listado de clientes (`sort`). */
enum CustomerSortField: string
{
    case Name = 'name';
    case CreatedAt = 'createdAt';
}
