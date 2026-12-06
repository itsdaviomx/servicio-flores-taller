<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application\Queries;

/** Lo que deben varias órdenes juntas: la suma de sus saldos y cuántas son. */
final readonly class OutstandingBalance
{
    public function __construct(
        public string $amount,
        public int $orders,
    ) {}
}
