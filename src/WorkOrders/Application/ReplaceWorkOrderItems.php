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

/** Reemplaza todas las partidas de la versión que se editó y recalcula totales. */
final readonly class ReplaceWorkOrderItems
{
    public function __construct(
        private WorkOrderRepository $orders,
        private WorkOrderItemsParser $parser,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    /** @param  list<WorkOrderItemInput>  $inputs */
    public function handle(WorkOrderId $id, int $expectedVersion, array $inputs): void
    {
        $order = $this->orders->find($id) ?? throw WorkOrderNotFound::withId($id);
        $order->ensureVersion($expectedVersion);
        $order->ensureOpen();

        $fields = new FieldParser;
        $items = $this->parser->parse($inputs, $fields, $order->serviceIds());

        if ($items !== null) {
            // El descuento no se toca aquí: si ya no cabe, el error va en las partidas.
            WorkOrderItemsParser::checkTotals($fields, $items, $order->details()->discount, 'items');
        }

        $fields->throwIfInvalid();
        assert($items !== null);

        $before = WorkOrderAudit::snapshot($order);
        $order->revise($order->details(), $items);
        $diff = AuditChange::between($before, WorkOrderAudit::snapshot($order));

        $this->transaction->run(function () use ($order, $diff): void {
            $this->orders->save($order);

            // Las mismas partidas de nuevo no dejan renglón.
            if ($diff !== []) {
                $this->audit->record(WorkOrderAudit::entry($order, AuditAction::Updated, $diff));
            }
        });
    }
}
