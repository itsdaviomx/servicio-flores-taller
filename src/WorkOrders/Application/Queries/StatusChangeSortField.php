<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application\Queries;

/** El historial de etapas se ordena por fecha (`sort=changedAt` o `-changedAt`). */
enum StatusChangeSortField: string
{
    case ChangedAt = 'changedAt';
}
