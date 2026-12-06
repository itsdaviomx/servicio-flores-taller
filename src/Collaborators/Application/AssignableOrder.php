<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application;

use Workshop\WorkOrders\Domain\WorkOrderId;

/** Lo que una asignación necesita saber de su orden. */
final readonly class AssignableOrder
{
    /** @param  string  $statusLabel  la etapa como se muestra ("Entregada") */
    public function __construct(
        public WorkOrderId $id,
        public string $number,
        public bool $closed,
        public string $statusLabel,
    ) {}
}
