<?php

declare(strict_types=1);

namespace Workshop\Payments\Infrastructure\Persistence;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Workshop\Payments\Application\Queries\PaymentQueries;
use Workshop\Payments\Application\Queries\PaymentView;
use Workshop\Payments\Application\Queries\ReportedPayment;
use Workshop\Payments\Application\Queries\ReportMonth;
use Workshop\Payments\Domain\PaymentId;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Domain\Money;
use Workshop\WorkOrders\Domain\WorkOrderId;

/**
 * Adaptador de lectura. Une orden, cliente y vehículo con JOIN sobre sus
 * tablas (sin pasar por los modelos de otros módulos), dados de baja
 * incluidos: un pago es historial.
 */
final readonly class EloquentPaymentQueries implements PaymentQueries
{
    public function __construct(private ConnectionInterface $connection) {}

    public function find(PaymentId $id): ?PaymentView
    {
        $record = $this->query()->where('payments.id', $id->toString())->first();

        return $record === null ? null : $this->toView($record);
    }

    public function forOrder(WorkOrderId $id, PageRequest $page, bool $newestFirst = false): ?Page
    {
        if (! $this->connection->table('work_orders')->where('id', $id->toString())->exists()) {
            return null;
        }

        $direction = $newestFirst ? 'desc' : 'asc';
        $paginator = $this->query()
            ->where('payments.work_order_id', $id->toString())
            ->orderBy('payments.paid_on', $direction)
            // UUIDv7: el id crece con el tiempo; desempata en el orden de captura.
            ->orderBy('payments.id', $direction)
            ->paginate($page->perPage, ['*'], 'page', $page->page);

        return new Page(
            array_values(array_map(fn (PaymentRecord $record): PaymentView => $this->toView($record), $paginator->items())),
            $paginator->total(),
            $page,
        );
    }

    public function paidIn(ReportMonth $month): array
    {
        $records = PaymentRecord::query()
            ->join('work_orders', 'work_orders.id', '=', 'payments.work_order_id')
            ->join('customers', 'customers.id', '=', 'work_orders.customer_id')
            ->join('vehicles', 'vehicles.id', '=', 'work_orders.vehicle_id')
            ->whereNull('payments.cancelled_at')
            ->whereBetween('payments.paid_on', [$month->firstDay()->toString(), $month->lastDay()->toString()])
            ->orderBy('payments.paid_on')
            ->orderBy('payments.id')
            ->select([
                'payments.*',
                'work_orders.number as work_order_number',
                'customers.name as customer_name',
                'customers.tax_id as customer_tax_id',
                'vehicles.make as vehicle_make',
                'vehicles.model as vehicle_model',
                'vehicles.year as vehicle_year',
                'vehicles.plate as vehicle_plate',
            ])
            ->get();

        return array_values($records->map(fn (PaymentRecord $record): ReportedPayment => new ReportedPayment(
            id: $record->id,
            paidOn: $record->paid_on,
            workOrderId: $record->work_order_id,
            workOrderNumber: $record->work_order_number ?? '',
            customerName: $record->customer_name ?? '',
            customerTaxId: $record->customer_tax_id,
            vehicleMake: $record->vehicle_make ?? '',
            vehicleModel: $record->vehicle_model ?? '',
            vehicleYear: $record->vehicle_year,
            vehiclePlate: $record->vehicle_plate,
            method: $record->method,
            amount: $record->amount,
            isDeposit: $record->is_deposit,
            invoiced: $record->invoiced,
            invoiceNumber: $record->invoice_number,
        ))->all());
    }

    /** @return Builder<PaymentRecord> */
    private function query(): Builder
    {
        return PaymentRecord::query()
            ->join('work_orders', 'work_orders.id', '=', 'payments.work_order_id')
            ->select([
                'payments.*',
                'work_orders.number as work_order_number',
                'work_orders.total as order_total',
            ])
            ->selectSub($this->paidSubquery(), 'order_paid');
    }

    /** Lo pagado de la orden: la suma de sus pagos no cancelados. */
    private function paidSubquery(): QueryBuilder
    {
        return $this->connection->table('payments as counted')
            ->selectRaw('round(coalesce(sum(counted.amount), 0), 2)')
            ->whereColumn('counted.work_order_id', 'work_orders.id')
            ->whereNull('counted.cancelled_at');
    }

    private function toView(PaymentRecord $record): PaymentView
    {
        $total = Money::fromDecimal($record->order_total ?? '0');
        $paid = Money::fromDecimal($record->order_paid ?? '0');

        return new PaymentView(
            id: $record->id,
            workOrderId: $record->work_order_id,
            workOrderNumber: $record->work_order_number ?? '',
            orderTotal: $total->toDecimal(),
            orderPaid: $paid->toDecimal(),
            orderBalance: $total->subtract($paid)->toDecimal(),
            amount: $record->amount,
            paidOn: $record->paid_on,
            method: $record->method,
            isDeposit: $record->is_deposit,
            invoiced: $record->invoiced,
            invoiceNumber: $record->invoice_number,
            notes: $record->notes,
            cancelledAt: $record->cancelled_at?->toDateTimeImmutable(),
            cancellationReason: $record->cancellation_reason,
            version: $record->version,
            createdAt: $record->created_at->toDateTimeImmutable(),
            updatedAt: $record->updated_at->toDateTimeImmutable(),
        );
    }
}
