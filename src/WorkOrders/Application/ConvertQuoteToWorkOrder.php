<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\IdGenerator;
use Workshop\Shared\Application\TransactionRunner;
use Workshop\WorkOrders\Domain\WorkOrder;
use Workshop\WorkOrders\Domain\WorkOrderConflict;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderRepository;

/**
 * El carro de una cotización aceptada llega al taller: la orden copia
 * cliente, vehículo, partidas y descuento de la cotización, y se le anota
 * la recepción. Una cotización se convierte en una sola orden.
 */
final readonly class ConvertQuoteToWorkOrder
{
    public function __construct(
        private ConvertibleQuotes $quotes,
        private WorkOrderRepository $orders,
        private VehicleOwners $vehicles,
        private WorkOrderNumbers $numbers,
        private IdGenerator $ids,
        private Clock $clock,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    /** @param  WorkOrderDetailsInput  $reception  sin descuento: se copia el de la cotización */
    public function handle(QuoteId $quoteId, WorkOrderDetailsInput $reception): WorkOrderId
    {
        $quote = $this->quotes->find($quoteId) ?? throw QuoteNotFound::withId($quoteId);

        if (! $quote->accepted) {
            throw WorkOrderConflict::quoteNotAccepted($quote->status);
        }

        $existing = $this->orders->numberForQuote($quoteId);

        if ($existing !== null) {
            throw WorkOrderConflict::quoteAlreadyConverted($existing);
        }

        if ($this->vehicles->ownerOf($quote->vehicleId) === null) {
            throw WorkOrderConflict::vehicleDeleted();
        }

        $fields = new FieldParser;
        $details = $reception->parse($fields);
        $fields->throwIfInvalid();
        assert($details !== null);

        $id = WorkOrderId::fromString($this->ids->next());

        $this->transaction->run(function () use ($id, $quote, $details): void {
            $number = $this->numbers->next($this->clock->today()->year());
            $order = WorkOrder::receive(
                $id,
                $number,
                $quote->id,
                $quote->customerId,
                $quote->vehicleId,
                $details->withDiscount($quote->discount),
                $quote->items,
                $this->clock->now(),
            );
            $this->orders->save($order);
            $this->audit->record(WorkOrderAudit::entry($order, AuditAction::Created, AuditChange::initial(WorkOrderAudit::snapshot($order))));
        });

        return $id;
    }
}
