<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Domain;

use Workshop\Quotes\Domain\QuoteId;

/** Puerto de salida: persistencia de órdenes con sus partidas e historial de etapas. */
interface WorkOrderRepository
{
    public function find(WorkOrderId $id): ?WorkOrder;

    /** Folio de la orden que salió de una cotización, si ya se convirtió. */
    public function numberForQuote(QuoteId $quoteId): ?WorkOrderNumber;

    /**
     * Alta (versión 1) o cambio, con los pasos nuevos del historial. Un
     * cambio guarda la versión siguiente solo si nadie la cambió desde que
     * se leyó; si no, VersionConflict.
     */
    public function save(WorkOrder $order): void;
}
