<?php

declare(strict_types=1);

namespace Workshop\Shared\Application;

/** Qué le pasó, como se guarda en la bitácora. */
enum AuditAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case Cancelled = 'cancelled';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Revoked = 'revoked';
}
