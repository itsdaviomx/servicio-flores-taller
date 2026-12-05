<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

use Workshop\Shared\Application\FieldParser;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;
use Workshop\WorkOrders\Domain\WorkOrderRepository;

/** Reemplaza todas las partidas de la versión que se editó y recalcula totales. */
final readonly class ReplaceWorkOrderItems
{
    public function __construct(
        private WorkOrderRepository $orders,
        private WorkOrderItemsParser $parser,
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

        $order->revise($order->details(), $items);
        $this->orders->save($order);
    }
}
