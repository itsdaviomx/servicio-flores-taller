<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\AuditEntry;
use Workshop\Shared\Application\AuditValue;
use Workshop\WorkOrders\Domain\WorkOrder;
use Workshop\WorkOrders\Domain\WorkOrderItem;

/** Qué anota la bitácora de una orden: lo que cambia el precio, y la cancelación. */
final class WorkOrderAudit
{
    /** @return array<string, string|null> partidas, descuento y total */
    public static function snapshot(WorkOrder $order): array
    {
        return [
            'items' => AuditValue::lines(array_map(
                static fn (WorkOrderItem $item): string => AuditValue::line($item->quantity, $item->description, $item->amount),
                $order->items(),
            )),
            'discount' => AuditValue::money($order->totals()->discount),
            'total' => AuditValue::money($order->totals()->total),
        ];
    }

    /** @param  list<AuditChange>  $changes */
    public static function entry(WorkOrder $order, AuditAction $action, array $changes): AuditEntry
    {
        return new AuditEntry(
            AuditEntity::WorkOrder,
            $order->id()->toString(),
            $action,
            $changes,
            subject: $order->number()->toString(),
            workOrderId: $order->id()->toString(),
            // La orden que sale de una cotización también aparece en los cambios de esa cotización.
            quoteId: $order->quoteId()?->toString(),
        );
    }
}
