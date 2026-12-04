<?php

declare(strict_types=1);

namespace Workshop\Catalog\Application\Queries;

/** Campos por los que se puede ordenar el catálogo (`sort`). */
enum ServiceSortField: string
{
    case Category = 'category';
    case SortOrder = 'sortOrder';
    case Name = 'name';
    case CreatedAt = 'createdAt';
}
