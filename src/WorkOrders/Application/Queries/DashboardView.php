<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application\Queries;

use Workshop\WorkOrders\Domain\WorkOrderStatus;

/**
 * El taller de un vistazo. Solo números: las listas (próximas entregas,
 * carros fuera, saldos) salen de los listados de órdenes y asignaciones.
 */
final readonly class DashboardView
{
    /**
     * @param  array<value-of<WorkOrderStatus>, int>  $byStatus  carros por etapa abierta, todas aunque estén en 0
     * @param  int  $onHold  abiertas en espera (refacciones o autorización)
     * @param  int  $overdue  abiertas con la entrega estimada antes de hoy
     * @param  int  $dueToday  abiertas que se prometieron para hoy
     * @param  int  $vehiclesOut  carros en el taller de un colaborador
     * @param  int  $vehiclesOutLate  de esos, los que ya debían haber regresado
     * @param  OutstandingBalance  $receivable  saldo pendiente de las órdenes no canceladas
     * @param  OutstandingBalance  $deliveredOwing  de ese saldo, el de carros ya entregados
     */
    public function __construct(
        public string $date,
        public array $byStatus,
        public int $onHold,
        public int $overdue,
        public int $dueToday,
        public int $vehiclesOut,
        public int $vehiclesOutLate,
        public OutstandingBalance $receivable,
        public OutstandingBalance $deliveredOwing,
    ) {}

    /** Carros en el taller: las órdenes abiertas, en cualquier etapa. */
    public function inShop(): int
    {
        return array_sum($this->byStatus);
    }
}
