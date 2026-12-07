<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\TransactionRunner;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;
use Workshop\WorkOrders\Domain\WorkOrderRepository;

/**
 * Cambia anotaciones y, si llegan, todas las partidas de la versión que se
 * editó (If-Match), en un solo guardado.
 */
final readonly class PatchWorkOrder
{
    public function __construct(
        private WorkOrderRepository $orders,
        private WorkOrderItemsParser $parser,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $changes  anotaciones (JSON Merge Patch)
     * @param  list<WorkOrderItemInput>|null  $itemInputs  la lista completa, o null si no cambia
     */
    public function handle(WorkOrderId $id, int $expectedVersion, array $changes, ?array $itemInputs = null): void
    {
        $order = $this->orders->find($id) ?? throw WorkOrderNotFound::withId($id);
        $order->ensureVersion($expectedVersion);
        $order->ensureOpen();

        $fields = new FieldParser;
        $input = WorkOrderDetailsInput::fromDetails($order->details())->withChanges($changes);
        $details = $input->parse($fields);
        $items = $itemInputs === null ? $order->items() : $this->parser->parse($itemInputs, $fields, $order->serviceIds());
        $discount = $details->discount ?? $input->validDiscount();

        if ($discount !== null && $items !== null) {
            // Si el descuento no cambió, lo que ya no cabe son las partidas.
            $field = $itemInputs !== null && ! array_key_exists('discount', $changes) ? 'items' : 'discount';
            WorkOrderItemsParser::checkTotals($fields, $items, $discount, $field);
        }

        $fields->throwIfInvalid();
        assert($details !== null && $items !== null);

        $before = WorkOrderAudit::snapshot($order);
        $order->revise($details, $items);
        $diff = AuditChange::between($before, WorkOrderAudit::snapshot($order));

        $this->transaction->run(function () use ($order, $diff): void {
            $this->orders->save($order);

            // Solo lo que cambia el precio: fechas, notas y kilometraje no van a la bitácora.
            if ($diff !== []) {
                $this->audit->record(WorkOrderAudit::entry($order, AuditAction::Updated, $diff));
            }
        });
    }
}
