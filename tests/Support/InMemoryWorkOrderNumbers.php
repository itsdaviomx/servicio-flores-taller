<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\WorkOrders\Application\WorkOrderNumbers;
use Workshop\WorkOrders\Domain\WorkOrderNumber;

/** Folios consecutivos por año, en memoria. */
final class InMemoryWorkOrderNumbers implements WorkOrderNumbers
{
    /** @var array<int, int> */
    private array $last = [];

    public function next(int $year): WorkOrderNumber
    {
        $this->last[$year] = ($this->last[$year] ?? 0) + 1;

        return WorkOrderNumber::forSequence($year, $this->last[$year]);
    }
}
