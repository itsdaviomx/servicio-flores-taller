<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Domain;

use DateTimeImmutable;
use Workshop\Catalog\Domain\ServiceId;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\VersionConflict;

/**
 * Orden de trabajo: un carro en el taller, de la recepción a la entrega.
 *
 * Nace recibida, con o sin cotización (si sale de una, copia sus partidas y
 * su descuento). Avanza por etapas y puede quedar en espera; cada cambio de
 * etapa queda en el historial. Entregada o cancelada ya no cambia.
 * `version` sube con cada cambio guardado (concurrencia optimista).
 */
final class WorkOrder
{
    public const MAX_ITEMS = 100;

    /** @var list<StatusChange> pasos del historial desde que se leyó: el repositorio los guarda */
    private array $newStatusChanges = [];

    /** @param  list<WorkOrderItem>  $items */
    private function __construct(
        private readonly WorkOrderId $id,
        private readonly WorkOrderNumber $number,
        private readonly ?QuoteId $quoteId,
        private readonly CustomerId $customerId,
        private readonly VehicleId $vehicleId,
        private WorkOrderStatus $status,
        private ?HoldReason $holdReason,
        private readonly DateTimeImmutable $receivedAt,
        private ?DateTimeImmutable $deliveredAt,
        private WorkOrderDetails $details,
        private array $items,
        private WorkOrderTotals $totals,
        private readonly int $version,
    ) {}

    /**
     * El carro llega al taller: la orden nace recibida y su historial empieza.
     *
     * @param  list<WorkOrderItem>  $items
     */
    public static function receive(
        WorkOrderId $id,
        WorkOrderNumber $number,
        ?QuoteId $quoteId,
        CustomerId $customerId,
        VehicleId $vehicleId,
        WorkOrderDetails $details,
        array $items,
        DateTimeImmutable $at,
    ): self {
        $items = self::checkedItems($items);
        $order = new self(
            $id, $number, $quoteId, $customerId, $vehicleId,
            WorkOrderStatus::Received, null, $at, null,
            $details, $items, self::totalsFor($items, $details), 1,
        );
        $order->newStatusChanges[] = new StatusChange(null, WorkOrderStatus::Received, null, null, false, $at);

        return $order;
    }

    /**
     * Reconstrucción desde la persistencia.
     *
     * @param  list<WorkOrderItem>  $items
     */
    public static function restore(
        WorkOrderId $id,
        WorkOrderNumber $number,
        ?QuoteId $quoteId,
        CustomerId $customerId,
        VehicleId $vehicleId,
        WorkOrderStatus $status,
        ?HoldReason $holdReason,
        DateTimeImmutable $receivedAt,
        ?DateTimeImmutable $deliveredAt,
        WorkOrderDetails $details,
        array $items,
        int $version,
    ): self {
        return new self(
            $id, $number, $quoteId, $customerId, $vehicleId, $status, $holdReason,
            $receivedAt, $deliveredAt, $details, $items, self::totalsFor($items, $details), $version,
        );
    }

    /**
     * @param  list<WorkOrderItem>  $items
     * @return list<WorkOrderItem>
     */
    public static function checkedItems(array $items): array
    {
        self::checkItemCount(count($items));

        return $items;
    }

    public static function checkItemCount(int $count): int
    {
        if ($count > self::MAX_ITEMS) {
            throw InvalidValue::because(sprintf('Una orden admite hasta %d partidas.', self::MAX_ITEMS));
        }

        return $count;
    }

    /**
     * Anotaciones y partidas juntas: los totales se validan una sola vez con
     * el resultado.
     *
     * @param  list<WorkOrderItem>  $items
     */
    public function revise(WorkOrderDetails $details, array $items): void
    {
        $this->ensureOpen();
        $items = self::checkedItems($items);
        $this->totals = self::totalsFor($items, $details);
        $this->details = $details;
        $this->items = $items;
    }

    /**
     * Nueva etapa, espera o ambas. Avanzar a cualquier etapa posterior se
     * vale; regresar (retrabajo) y cancelar piden nota. Entregar registra
     * la fecha de entrega.
     */
    public function changeStatus(WorkOrderStatus $to, ?HoldReason $holdReason, ?string $note, bool $visibleToCustomer, DateTimeImmutable $at): void
    {
        $this->ensureOpen();
        self::checkHold($to, $holdReason);
        $this->checkIsChange($to, $holdReason);
        $this->status->checkTransition($to, $note);

        $this->newStatusChanges[] = new StatusChange($this->status, $to, $holdReason, $note, $visibleToCustomer, $at);
        $this->status = $to;
        $this->holdReason = $holdReason;

        if ($to === WorkOrderStatus::Delivered) {
            $this->deliveredAt = $at;
        }
    }

    /** Una orden entregada o cancelada no queda en espera. */
    public static function checkHold(WorkOrderStatus $to, ?HoldReason $holdReason): void
    {
        if ($to->isClosed() && $holdReason !== null) {
            throw InvalidValue::because(sprintf('Una orden %s no queda en espera.', mb_strtolower($to->label())));
        }
    }

    /** Misma etapa y misma espera: no hay nada que registrar. */
    public function checkIsChange(WorkOrderStatus $to, ?HoldReason $holdReason): void
    {
        if ($to === $this->status && $holdReason === $this->holdReason) {
            throw InvalidValue::because(sprintf(
                'La orden ya está en «%s»%s.',
                $to->label(),
                $holdReason === null ? '' : ' ('.mb_strtolower($holdReason->label()).')',
            ));
        }
    }

    public function ensureOpen(): void
    {
        if ($this->status->isClosed()) {
            throw WorkOrderConflict::closed($this->status);
        }
    }

    public function ensureVersion(int $expected): void
    {
        if ($expected !== $this->version) {
            throw VersionConflict::on('La orden', $expected, $this->version);
        }
    }

    /** @return list<StatusChange> */
    public function newStatusChanges(): array
    {
        return $this->newStatusChanges;
    }

    /** @return list<ServiceId> servicios que ya referencian sus partidas */
    public function serviceIds(): array
    {
        return array_values(array_filter(array_map(fn (WorkOrderItem $item): ?ServiceId => $item->serviceId, $this->items)));
    }

    public function id(): WorkOrderId
    {
        return $this->id;
    }

    public function number(): WorkOrderNumber
    {
        return $this->number;
    }

    public function quoteId(): ?QuoteId
    {
        return $this->quoteId;
    }

    public function customerId(): CustomerId
    {
        return $this->customerId;
    }

    public function vehicleId(): VehicleId
    {
        return $this->vehicleId;
    }

    public function status(): WorkOrderStatus
    {
        return $this->status;
    }

    public function holdReason(): ?HoldReason
    {
        return $this->holdReason;
    }

    public function receivedAt(): DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function deliveredAt(): ?DateTimeImmutable
    {
        return $this->deliveredAt;
    }

    public function details(): WorkOrderDetails
    {
        return $this->details;
    }

    /** @return list<WorkOrderItem> */
    public function items(): array
    {
        return $this->items;
    }

    public function totals(): WorkOrderTotals
    {
        return $this->totals;
    }

    /** Versión con la que se leyó. */
    public function version(): int
    {
        return $this->version;
    }

    /** @param  list<WorkOrderItem>  $items */
    private static function totalsFor(array $items, WorkOrderDetails $details): WorkOrderTotals
    {
        return new WorkOrderTotals(WorkOrderTotals::subtotalOf($items), $details->discount);
    }
}
