<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application\Queries;

/** Campos por los que se pueden ordenar las cotizaciones (`sort`). */
enum QuoteSortField: string
{
    case CreatedAt = 'createdAt';
    case IssuedOn = 'issuedOn';
    case Number = 'number';
    case Total = 'total';
}
