<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

use Workshop\WorkOrders\Domain\WorkOrderNumber;

/** Puerto: siguiente folio del año, sin repetir ni saltar números. */
interface WorkOrderNumbers
{
    public function next(int $year): WorkOrderNumber;
}
