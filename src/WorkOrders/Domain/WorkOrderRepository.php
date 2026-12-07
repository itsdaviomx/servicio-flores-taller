<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Domain;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Domain\QuoteId;

/** Puerto de salida: persistencia de órdenes con sus partidas e historial de etapas. */
interface WorkOrderRepository
{
    public function find(WorkOrderId $id): ?WorkOrder;

    /** Folio de la orden que salió de una cotización, si ya se convirtió. */
    public function numberForQuote(QuoteId $quoteId): ?WorkOrderNumber;

    /**
     * Órdenes abiertas a nombre del cliente o de los vehículos que hoy son
     * suyos (la orden conserva al dueño de cuando se abrió).
     */
    public function countOpenForCustomer(CustomerId $customerId): int;

    /** Órdenes abiertas del vehículo. */
    public function countOpenForVehicle(VehicleId $vehicleId): int;

    /**
     * Alta (versión 1) o cambio, con los pasos nuevos del historial. Un
     * cambio guarda la versión siguiente solo si nadie la cambió desde que
     * se leyó; si no, VersionConflict.
     */
    public function save(WorkOrder $order): void;
}
