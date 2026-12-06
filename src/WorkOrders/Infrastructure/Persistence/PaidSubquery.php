<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Persistence;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/**
 * Lo pagado de cada orden: la suma de sus pagos no cancelados. Lectura plana
 * de `payments`, para usarse como subconsulta correlacionada con `work_orders`.
 */
final class PaidSubquery
{
    public static function of(ConnectionInterface $connection): Builder
    {
        return $connection->table('payments')
            ->selectRaw('round(coalesce(sum(payments.amount), 0), 2)')
            ->whereColumn('payments.work_order_id', 'work_orders.id')
            ->whereNull('payments.cancelled_at');
    }
}
