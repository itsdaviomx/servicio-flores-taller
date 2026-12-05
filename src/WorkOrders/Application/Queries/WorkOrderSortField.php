<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application\Queries;

/** Campos por los que se pueden ordenar las órdenes (`sort`). */
enum WorkOrderSortField: string
{
    case ReceivedAt = 'receivedAt';
    case PromisedOn = 'promisedOn';
    case Number = 'number';
    case Total = 'total';
}
