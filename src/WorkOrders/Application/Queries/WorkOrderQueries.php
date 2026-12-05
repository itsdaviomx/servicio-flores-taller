<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application\Queries;

use Workshop\Shared\Application\Page;
use Workshop\Shared\Application\PageRequest;
use Workshop\WorkOrders\Domain\WorkOrderId;

/** Puerto de lectura de órdenes. */
interface WorkOrderQueries
{
    /**
     * Busca por folio, cliente o placas; filtra por etapa, cliente, vehículo,
     * entrega vencida o saldo pendiente.
     *
     * @return Page<WorkOrderView> sin partidas
     */
    public function search(WorkOrderSearch $search): Page;

    /** Detalle con partidas, o null si no existe. */
    public function find(WorkOrderId $id): ?WorkOrderView;

    /**
     * Historial de etapas (por omisión, del más reciente al primero); null
     * si la orden no existe.
     *
     * @return Page<StatusChangeView>|null
     */
    public function statusChanges(WorkOrderId $id, PageRequest $page, bool $oldestFirst = false): ?Page;
}
