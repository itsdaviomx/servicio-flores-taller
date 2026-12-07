<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Http\V1;

/** Orden de los links: `-createdAt` (defecto, el más nuevo primero) o `createdAt`. */
enum PortalLinkSortField: string
{
    case CreatedAt = 'createdAt';
}
