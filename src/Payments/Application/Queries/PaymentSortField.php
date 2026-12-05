<?php

declare(strict_types=1);

namespace Workshop\Payments\Application\Queries;

/** Los pagos de una orden se ordenan por fecha de pago (`sort=paidOn` o `-paidOn`). */
enum PaymentSortField: string
{
    case PaidOn = 'paidOn';
}
