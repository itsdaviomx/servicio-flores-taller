<?php

declare(strict_types=1);

namespace Workshop\Audit\Infrastructure\Http\V1;

/** Campos por los que se ordena la bitácora: `sort=createdAt` o `sort=-createdAt`. */
enum AuditLogSortField: string
{
    case CreatedAt = 'createdAt';
}
