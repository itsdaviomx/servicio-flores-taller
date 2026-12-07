<?php

declare(strict_types=1);

namespace Workshop\Shared\Application;

/** Qué tipo de cosa cambió, como se guarda en la bitácora. */
enum AuditEntity: string
{
    case Customer = 'customer';
    case Vehicle = 'vehicle';
    case Quote = 'quote';
    case WorkOrder = 'work_order';
    case Payment = 'payment';
    case Assignment = 'assignment';
    case PortalLink = 'portal_link';
    case Photo = 'photo';
}
