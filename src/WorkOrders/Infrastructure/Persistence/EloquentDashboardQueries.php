<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Persistence;

use Illuminate\Database\ConnectionInterface;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\Money;
use Workshop\WorkOrders\Application\Queries\DashboardQueries;
use Workshop\WorkOrders\Application\Queries\DashboardView;
use Workshop\WorkOrders\Application\Queries\OutstandingBalance;
use Workshop\WorkOrders\Domain\WorkOrderStatus;

/**
 * Tres consultas agregadas: órdenes abiertas por etapa, carros en el taller
 * de un colaborador (lectura plana de `assignments`, como el listado) y
 * órdenes con saldo. Los saldos se suman con Money, no en SQL: SQLite los
 * sumaría como flotantes.
 */
final readonly class EloquentDashboardQueries implements DashboardQueries
{
    public function __construct(private ConnectionInterface $connection) {}

    public function summary(CalendarDate $today): DashboardView
    {
        $date = $today->toString();
        $open = array_map(fn (WorkOrderStatus $status): string => $status->value, WorkOrderStatus::open());

        $vehicles = [];
        $onHold = $overdue = $dueToday = 0;

        $stages = $this->connection->table('work_orders')
            ->select('status')
            ->selectRaw('count(*) as vehicles')
            ->selectRaw('sum(case when hold_reason is not null then 1 else 0 end) as on_hold')
            ->selectRaw('sum(case when promised_on < ? then 1 else 0 end) as overdue', [$date])
            ->selectRaw('sum(case when promised_on = ? then 1 else 0 end) as due_today', [$date])
            ->whereIn('status', $open)
            ->groupBy('status')
            ->get();

        foreach ($stages as $stage) {
            $status = is_string($stage->status ?? null) ? $stage->status : '';
            $vehicles[$status] = self::count($stage->vehicles ?? null);
            $onHold += self::count($stage->on_hold ?? null);
            $overdue += self::count($stage->overdue ?? null);
            $dueToday += self::count($stage->due_today ?? null);
        }

        // Todas las etapas abiertas, en orden, aunque no haya carros en alguna.
        $byStatus = [];

        foreach (WorkOrderStatus::open() as $status) {
            $byStatus[$status->value] = $vehicles[$status->value] ?? 0;
        }

        // Un carro fuera por orden aunque hubiera dos asignaciones abiertas; igual que el filtro de órdenes.
        $out = $this->connection->table('assignments')
            ->selectRaw('count(distinct work_order_id) as vehicles')
            ->selectRaw('count(distinct case when expected_back_on < ? then work_order_id end) as late', [$date])
            ->where('status', 'open')
            ->where('vehicle_location', 'collaborator')
            ->first();

        [$receivable, $deliveredOwing] = $this->balances();

        return new DashboardView(
            date: $date,
            byStatus: $byStatus,
            onHold: $onHold,
            overdue: $overdue,
            dueToday: $dueToday,
            vehiclesOut: self::count($out->vehicles ?? null),
            vehiclesOutLate: self::count($out->late ?? null),
            receivable: $receivable,
            deliveredOwing: $deliveredOwing,
        );
    }

    /**
     * Saldo pendiente de las no canceladas, y la parte de las ya entregadas.
     * Lo pagado de más no descuenta lo que deben otras.
     *
     * @return array{OutstandingBalance, OutstandingBalance}
     */
    private function balances(): array
    {
        $owing = WorkOrderRecord::query()
            ->select(['work_orders.status', 'work_orders.total'])
            ->selectSub(PaidSubquery::of($this->connection), 'paid')
            ->where('work_orders.status', '!=', WorkOrderStatus::Cancelled->value)
            ->where('work_orders.total', '>', PaidSubquery::of($this->connection))
            ->get();

        $all = $delivered = Money::zero();
        $allOrders = $deliveredOrders = 0;

        foreach ($owing as $order) {
            $balance = Money::fromDecimal($order->total)->subtract(Money::fromDecimal($order->paid ?? '0'));

            if ($balance->isNegative() || $balance->isZero()) {
                continue;
            }

            $all = $all->add($balance);
            $allOrders++;

            if ($order->status === WorkOrderStatus::Delivered->value) {
                $delivered = $delivered->add($balance);
                $deliveredOrders++;
            }
        }

        return [
            new OutstandingBalance($all->toDecimal(), $allOrders),
            new OutstandingBalance($delivered->toDecimal(), $deliveredOrders),
        ];
    }

    private static function count(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
