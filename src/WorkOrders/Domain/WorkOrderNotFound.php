<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Domain;

use Workshop\Shared\Domain\NotFound;

final class WorkOrderNotFound extends NotFound
{
    public static function withId(WorkOrderId $id): self
    {
        return new self(sprintf('No existe la orden %s.', $id->toString()));
    }

    public function errorCode(): string
    {
        return 'WORK_ORDER_NOT_FOUND';
    }
}
