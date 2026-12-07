<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\IdGenerator;
use Workshop\Shared\Application\TransactionRunner;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\WorkOrders\Domain\WorkOrder;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderRepository;

/**
 * Orden sin cotización previa: llega un carro y se abre la orden con lo que
 * se anotó al recibirlo. El cliente es el dueño actual del vehículo.
 */
final readonly class RegisterWorkOrder
{
    public function __construct(
        private WorkOrderRepository $orders,
        private VehicleOwners $vehicles,
        private WorkOrderItemsParser $items,
        private WorkOrderNumbers $numbers,
        private IdGenerator $ids,
        private Clock $clock,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    public function handle(WorkOrderInput $input): WorkOrderId
    {
        $fields = new FieldParser;
        $vehicleId = $fields->parse('vehicleId', fn (): VehicleId => VehicleId::fromString(
            $input->vehicleId ?? throw InvalidValue::because('Falta el vehículo.'),
        ));
        $ownerId = $vehicleId === null ? null : $fields->parse('vehicleId', fn (): CustomerId => $this->vehicles->ownerOf($vehicleId)
            ?? throw InvalidValue::because('El vehículo no existe o fue dado de baja.'));
        $details = $input->details->parse($fields);
        $items = $this->items->parse($input->items, $fields);
        $discount = $details->discount ?? $input->details->validDiscount();

        if ($discount !== null && $items !== null) {
            WorkOrderItemsParser::checkTotals($fields, $items, $discount, 'discount');
        }

        $fields->throwIfInvalid();
        assert($vehicleId !== null && $ownerId !== null && $details !== null && $items !== null);

        $id = WorkOrderId::fromString($this->ids->next());

        $this->transaction->run(function () use ($id, $ownerId, $vehicleId, $details, $items): void {
            $number = $this->numbers->next($this->clock->today()->year());
            $order = WorkOrder::receive($id, $number, null, $ownerId, $vehicleId, $details, $items, $this->clock->now());
            $this->orders->save($order);
            $this->audit->record(WorkOrderAudit::entry($order, AuditAction::Created, AuditChange::initial(WorkOrderAudit::snapshot($order))));
        });

        return $id;
    }
}
