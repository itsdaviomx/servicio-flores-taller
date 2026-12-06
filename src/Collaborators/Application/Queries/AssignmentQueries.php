<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application\Queries;

use Workshop\Collaborators\Domain\AssignmentId;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Application\PageRequest;
use Workshop\WorkOrders\Domain\WorkOrderId;

/** Puerto de lectura de asignaciones. */
interface AssignmentQueries
{
    /** @return Page<AssignmentView> */
    public function search(AssignmentSearch $search): Page;

    /**
     * Todas las de una orden, terminadas y canceladas incluidas.
     *
     * @return Page<AssignmentView>|null null si la orden no existe
     */
    public function forOrder(WorkOrderId $orderId, PageRequest $page, bool $newestFirst = false): ?Page;

    public function find(AssignmentId $id): ?AssignmentView;
}
