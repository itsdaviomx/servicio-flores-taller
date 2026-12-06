<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Persistence;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Infrastructure\Persistence\LikePattern;
use Workshop\WorkOrders\Application\Queries\OffsiteView;
use Workshop\WorkOrders\Application\Queries\StatusChangeView;
use Workshop\WorkOrders\Application\Queries\WorkOrderItemView;
use Workshop\WorkOrders\Application\Queries\WorkOrderQueries;
use Workshop\WorkOrders\Application\Queries\WorkOrderSearch;
use Workshop\WorkOrders\Application\Queries\WorkOrderSortField;
use Workshop\WorkOrders\Application\Queries\WorkOrderView;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderStatus;

/**
 * Adaptador de lectura. Une cotización, cliente y vehículo con JOIN sobre
 * sus tablas (sin pasar por los modelos de otros módulos) e incluye los
 * dados de baja: la orden es historial. Lo pagado sale de `payments`; con
 * quién está el carro, de `assignments` (lectura plana, sin el código de
 * colaboradores).
 */
final readonly class EloquentWorkOrderQueries implements WorkOrderQueries
{
    public function __construct(private ConnectionInterface $connection) {}

    public function search(WorkOrderSearch $search): Page
    {
        $query = $this->query();

        if ($search->statuses !== []) {
            $query->whereIn('work_orders.status', array_map(fn (WorkOrderStatus $status): string => $status->value, $search->statuses));
        }

        if ($search->customerId !== null) {
            $query->where('work_orders.customer_id', $search->customerId->toString());
        }

        if ($search->vehicleId !== null) {
            $query->where('work_orders.vehicle_id', $search->vehicleId->toString());
        }

        if ($search->overdueOn !== null) {
            $query->where('work_orders.promised_on', '<', $search->overdueOn->toString())
                ->whereIn('work_orders.status', array_map(fn (WorkOrderStatus $status): string => $status->value, WorkOrderStatus::open()));
        }

        if ($search->owing) {
            $query->where('work_orders.status', '!=', WorkOrderStatus::Cancelled->value)
                ->where('work_orders.total', '>', $this->paidSubquery());
        }

        if ($search->atCollaborator) {
            $query->whereNotNull('offsite.id');
        }

        if ($search->text !== null) {
            $text = $search->text;
            // Las placas se guardan sin espacios ni guiones: "TNM-12-34" encuentra TNM1234.
            $compact = mb_strtoupper(preg_replace('/[\s\-]/', '', $text) ?? '');

            $query->where(function (Builder $where) use ($text, $compact): void {
                LikePattern::orWhereContains($where, 'work_orders.number', $text);
                LikePattern::orWhereContains($where, 'customers.name', $text);

                if ($compact !== '') {
                    LikePattern::orWhereContains($where, 'vehicles.plate', $compact);
                }
            });
        }

        foreach ($search->sorts as $sort) {
            $column = match ($sort->field) {
                WorkOrderSortField::ReceivedAt => 'work_orders.received_at',
                WorkOrderSortField::PromisedOn => 'work_orders.promised_on',
                WorkOrderSortField::Number => 'work_orders.number',
                WorkOrderSortField::Total => 'work_orders.total',
            };

            // Sin entrega estimada, al final en los dos sentidos (MySQL las pone primero al subir).
            if ($sort->field === WorkOrderSortField::PromisedOn) {
                $query->orderByRaw('work_orders.promised_on IS NULL');
            }

            $query->orderBy($column, $sort->descending ? 'desc' : 'asc');
        }

        // Desempate estable: la paginación no repite ni salta filas.
        $query->orderBy('work_orders.id');

        $paginator = $query->paginate($search->page->perPage, ['*'], 'page', $search->page->page);

        return new Page(
            array_values(array_map(fn (WorkOrderRecord $record): WorkOrderView => $this->toView($record), $paginator->items())),
            $paginator->total(),
            $search->page,
        );
    }

    public function find(WorkOrderId $id): ?WorkOrderView
    {
        $record = $this->query()->with('items')->where('work_orders.id', $id->toString())->first();

        return $record === null ? null : $this->toView($record, withItems: true);
    }

    public function statusChanges(WorkOrderId $id, PageRequest $page, bool $oldestFirst = false): ?Page
    {
        if (! WorkOrderRecord::query()->whereKey($id->toString())->exists()) {
            return null;
        }

        $paginator = WorkOrderStatusChangeRecord::query()
            ->where('work_order_id', $id->toString())
            // El id crece con cada paso: es el orden en que pasaron.
            ->orderBy('id', $oldestFirst ? 'asc' : 'desc')
            ->paginate($page->perPage, ['*'], 'page', $page->page);

        return new Page(
            array_values(array_map(fn (WorkOrderStatusChangeRecord $change): StatusChangeView => new StatusChangeView(
                fromStatus: $change->from_status,
                toStatus: $change->to_status,
                holdReason: $change->hold_reason,
                note: $change->note,
                visibleToCustomer: $change->visible_to_customer,
                changedAt: $change->created_at->toDateTimeImmutable(),
            ), $paginator->items())),
            $paginator->total(),
            $page,
        );
    }

    /** @return EloquentBuilder<WorkOrderRecord> */
    private function query(): EloquentBuilder
    {
        return WorkOrderRecord::query()
            ->leftJoin('quotes', 'quotes.id', '=', 'work_orders.quote_id')
            ->join('customers', 'customers.id', '=', 'work_orders.customer_id')
            ->join('vehicles', 'vehicles.id', '=', 'work_orders.vehicle_id')
            ->leftJoin('assignments as offsite', function (JoinClause $join): void {
                $join->where('offsite.id', '=', $this->offsiteSubquery(...));
            })
            ->leftJoin('collaborators as offsite_collaborator', 'offsite_collaborator.id', '=', 'offsite.collaborator_id')
            ->select([
                'work_orders.*',
                'quotes.number as quote_number',
                'customers.name as customer_name',
                'vehicles.make as vehicle_make',
                'vehicles.model as vehicle_model',
                'vehicles.year as vehicle_year',
                'vehicles.plate as vehicle_plate',
                'offsite.id as offsite_assignment_id',
                'offsite.collaborator_id as offsite_collaborator_id',
                'offsite_collaborator.contact_name as offsite_contact_name',
                'offsite_collaborator.workshop_name as offsite_workshop_name',
                'offsite.sent_on as offsite_sent_on',
                'offsite.expected_back_on as offsite_expected_back_on',
            ])
            ->selectSub($this->paidSubquery(), 'paid');
    }

    /**
     * La asignación abierta que tiene el carro fuera del taller. Debería haber
     * una a lo más; si hubiera dos, gana la más reciente y la orden no se repite.
     */
    private function offsiteSubquery(QueryBuilder $sub): void
    {
        $sub->from('assignments')
            ->select('assignments.id')
            ->whereColumn('assignments.work_order_id', 'work_orders.id')
            ->where('assignments.status', 'open')
            ->where('assignments.vehicle_location', 'collaborator')
            ->orderByDesc('assignments.sent_on')
            ->orderByDesc('assignments.id')
            ->limit(1);
    }

    /** Lo pagado de la orden: la suma de sus pagos no cancelados. */
    private function paidSubquery(): QueryBuilder
    {
        return $this->connection->table('payments')
            ->selectRaw('round(coalesce(sum(payments.amount), 0), 2)')
            ->whereColumn('payments.work_order_id', 'work_orders.id')
            ->whereNull('payments.cancelled_at');
    }

    private function toView(WorkOrderRecord $record, bool $withItems = false): WorkOrderView
    {
        $paid = Money::fromDecimal($record->paid ?? '0');

        return new WorkOrderView(
            id: $record->id,
            number: $record->number,
            status: $record->status,
            holdReason: $record->hold_reason,
            quoteId: $record->quote_id,
            quoteNumber: $record->quote_number,
            customerId: $record->customer_id,
            customerName: $record->customer_name ?? '',
            vehicleId: $record->vehicle_id,
            vehicleMake: $record->vehicle_make ?? '',
            vehicleModel: $record->vehicle_model ?? '',
            vehicleYear: $record->vehicle_year,
            vehiclePlate: $record->vehicle_plate,
            receivedAt: $record->received_at->toDateTimeImmutable(),
            promisedOn: $record->promised_on,
            deliveredAt: $record->delivered_at?->toDateTimeImmutable(),
            mileage: $record->mileage,
            fuelEighths: $record->fuel_eighths,
            existingDamage: $record->existing_damage,
            belongings: $record->belongings,
            subtotal: $record->subtotal,
            discount: $record->discount,
            total: $record->total,
            paid: $paid->toDecimal(),
            balance: Money::fromDecimal($record->total)->subtract($paid)->toDecimal(),
            notes: $record->notes,
            version: $record->version,
            createdAt: $record->created_at->toDateTimeImmutable(),
            updatedAt: $record->updated_at->toDateTimeImmutable(),
            items: $withItems
                ? array_values($record->items->map(fn (WorkOrderItemRecord $item): WorkOrderItemView => new WorkOrderItemView(
                    serviceId: $item->service_id,
                    description: $item->description,
                    quantity: $item->quantity,
                    unitPrice: $item->unit_price,
                    amount: $item->amount,
                ))->all())
                : null,
            atCollaborator: $record->offsite_assignment_id === null ? null : new OffsiteView(
                assignmentId: $record->offsite_assignment_id,
                collaboratorId: $record->offsite_collaborator_id ?? '',
                contactName: $record->offsite_contact_name ?? '',
                workshopName: $record->offsite_workshop_name,
                sentOn: $record->offsite_sent_on ?? '',
                expectedBackOn: $record->offsite_expected_back_on,
            ),
        );
    }
}
