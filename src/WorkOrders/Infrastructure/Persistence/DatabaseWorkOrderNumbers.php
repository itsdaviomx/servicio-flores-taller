<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Persistence;

use Workshop\Shared\Infrastructure\Persistence\DocumentSequence;
use Workshop\WorkOrders\Application\WorkOrderNumbers;
use Workshop\WorkOrders\Domain\WorkOrderNumber;

/** Folios de orden con la serie "work-orders-AAAA" (reinicia cada año). */
final readonly class DatabaseWorkOrderNumbers implements WorkOrderNumbers
{
    public function __construct(private DocumentSequence $sequence) {}

    public function next(int $year): WorkOrderNumber
    {
        return WorkOrderNumber::forSequence($year, $this->sequence->next("work-orders-{$year}"));
    }
}
