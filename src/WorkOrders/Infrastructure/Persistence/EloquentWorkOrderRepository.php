<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Persistence;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Workshop\Catalog\Domain\ServiceId;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Quantity;
use Workshop\Shared\Domain\VersionConflict;
use Workshop\WorkOrders\Domain\HoldReason;
use Workshop\WorkOrders\Domain\StatusChange;
use Workshop\WorkOrders\Domain\WorkOrder;
use Workshop\WorkOrders\Domain\WorkOrderConflict;
use Workshop\WorkOrders\Domain\WorkOrderDetails;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderItem;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;
use Workshop\WorkOrders\Domain\WorkOrderNumber;
use Workshop\WorkOrders\Domain\WorkOrderRepository;
use Workshop\WorkOrders\Domain\WorkOrderStatus;

/**
 * Adaptador: implementa WorkOrderRepository con Eloquent. La concurrencia
 * optimista se resuelve en la base (`UPDATE … WHERE version = leída`) y
 * "una orden por cotización", con el índice único de `quote_id`.
 */
final readonly class EloquentWorkOrderRepository implements WorkOrderRepository
{
    public function __construct(private ConnectionInterface $connection) {}

    public function find(WorkOrderId $id): ?WorkOrder
    {
        $record = WorkOrderRecord::query()->with('items')->find($id->toString());

        return $record === null ? null : $this->toDomain($record);
    }

    public function numberForQuote(QuoteId $quoteId): ?WorkOrderNumber
    {
        $number = WorkOrderRecord::query()->where('quote_id', $quoteId->toString())->value('number');

        return is_string($number) ? WorkOrderNumber::fromString($number) : null;
    }

    public function countOpenForCustomer(CustomerId $customerId): int
    {
        $id = $customerId->toString();

        return $this->open()
            ->where(function (Builder $query) use ($id): void {
                $query->where('customer_id', $id)->orWhereIn(
                    'vehicle_id',
                    $this->connection->table('vehicles')->select('id')->where('customer_id', $id)->whereNull('deleted_at'),
                );
            })
            ->count();
    }

    public function countOpenForVehicle(VehicleId $vehicleId): int
    {
        return $this->open()->where('vehicle_id', $vehicleId->toString())->count();
    }

    /** @return EloquentBuilder<WorkOrderRecord> */
    private function open(): EloquentBuilder
    {
        return WorkOrderRecord::query()
            ->whereIn('status', array_map(fn (WorkOrderStatus $status): string => $status->value, WorkOrderStatus::open()));
    }

    public function save(WorkOrder $order): void
    {
        try {
            $this->connection->transaction(fn () => $this->write($order));
        } catch (UniqueConstraintViolationException $error) {
            // Dos conversiones de la misma cotización al mismo tiempo: la otra ganó.
            $quoteId = $order->quoteId();
            $existing = $quoteId === null ? null : $this->numberForQuote($quoteId);

            throw $existing === null ? $error : WorkOrderConflict::quoteAlreadyConverted($existing);
        }
    }

    private function write(WorkOrder $order): void
    {
        $id = $order->id()->toString();

        if (WorkOrderRecord::query()->whereKey($id)->exists()) {
            $this->updateVersioned($order);
            WorkOrderItemRecord::query()->where('work_order_id', $id)->delete();
        } else {
            $record = new WorkOrderRecord;
            $record->forceFill([
                'id' => $id,
                'number' => $order->number()->toString(),
                'quote_id' => $order->quoteId()?->toString(),
                'customer_id' => $order->customerId()->toString(),
                'vehicle_id' => $order->vehicleId()->toString(),
                'received_at' => self::utc($order->receivedAt()),
                'version' => $order->version(),
                ...$this->columns($order),
            ]);
            $record->save();
        }

        WorkOrderItemRecord::query()->insert(array_map(
            fn (WorkOrderItem $item, int $position): array => [
                'id' => (string) Str::uuid7(),
                'work_order_id' => $id,
                'service_id' => $item->serviceId?->toString(),
                'description' => $item->description,
                'quantity' => $item->quantity->toDecimal(),
                'unit_price' => $item->unitPrice->toDecimal(),
                'amount' => $item->amount->toDecimal(),
                'position' => $position,
            ],
            $order->items(),
            array_keys($order->items()),
        ));

        WorkOrderStatusChangeRecord::query()->insert(array_map(
            fn (StatusChange $change): array => [
                'work_order_id' => $id,
                'from_status' => $change->from?->value,
                'to_status' => $change->to->value,
                'hold_reason' => $change->holdReason?->value,
                'note' => $change->note,
                'visible_to_customer' => $change->visibleToCustomer,
                'created_at' => self::utc($change->at),
            ],
            $order->newStatusChanges(),
        ));
    }

    /** Guarda la versión siguiente solo si sigue siendo la que se leyó. */
    private function updateVersioned(WorkOrder $order): void
    {
        $id = $order->id()->toString();

        $updated = WorkOrderRecord::query()
            ->whereKey($id)
            ->where('version', $order->version())
            ->update([...$this->columns($order), 'version' => $order->version() + 1]);

        if ($updated === 0) {
            $current = WorkOrderRecord::query()->find($id);

            throw $current === null
                ? WorkOrderNotFound::withId($order->id())
                : VersionConflict::on('La orden', $order->version(), $current->version);
        }
    }

    /** La base guarda en UTC, como la aplicación. */
    private static function utc(DateTimeImmutable $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->utc();
    }

    /** @return array<string, string|int|CarbonImmutable|null> lo que cambia después del alta */
    private function columns(WorkOrder $order): array
    {
        $details = $order->details();
        $totals = $order->totals();
        $deliveredAt = $order->deliveredAt();

        return [
            'status' => $order->status()->value,
            'hold_reason' => $order->holdReason()?->value,
            'promised_on' => $details->promisedOn?->toString(),
            'delivered_at' => $deliveredAt === null ? null : self::utc($deliveredAt),
            'mileage' => $details->mileage,
            'fuel_eighths' => $details->fuelEighths,
            'existing_damage' => $details->existingDamage,
            'belongings' => $details->belongings,
            'subtotal' => $totals->subtotal->toDecimal(),
            'discount' => $totals->discount->toDecimal(),
            'total' => $totals->total->toDecimal(),
            'notes' => $details->notes,
        ];
    }

    private function toDomain(WorkOrderRecord $record): WorkOrder
    {
        return WorkOrder::restore(
            WorkOrderId::fromString($record->id),
            WorkOrderNumber::fromString($record->number),
            $record->quote_id === null ? null : QuoteId::fromString($record->quote_id),
            CustomerId::fromString($record->customer_id),
            VehicleId::fromString($record->vehicle_id),
            WorkOrderStatus::from($record->status),
            $record->hold_reason === null ? null : HoldReason::from($record->hold_reason),
            $record->received_at->toDateTimeImmutable(),
            $record->delivered_at?->toDateTimeImmutable(),
            new WorkOrderDetails(
                $record->promised_on === null ? null : CalendarDate::fromString($record->promised_on),
                $record->mileage,
                $record->fuel_eighths,
                $record->existing_damage,
                $record->belongings,
                $record->notes,
                Money::fromDecimal($record->discount),
            ),
            array_values($record->items->map(fn (WorkOrderItemRecord $item): WorkOrderItem => new WorkOrderItem(
                $item->service_id === null ? null : ServiceId::fromString($item->service_id),
                $item->description,
                Quantity::fromDecimal($item->quantity),
                Money::fromDecimal($item->unit_price),
            ))->all()),
            $record->version,
        );
    }
}
