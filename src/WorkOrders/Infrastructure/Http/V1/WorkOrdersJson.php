<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiJson;
use Workshop\WorkOrders\Application\Queries\DashboardView;
use Workshop\WorkOrders\Application\Queries\OutstandingBalance;
use Workshop\WorkOrders\Application\Queries\StatusChangeView;
use Workshop\WorkOrders\Application\Queries\WorkOrderItemView;
use Workshop\WorkOrders\Application\Queries\WorkOrderView;

/** Contrato JSON de salida del módulo (camelCase; dinero y cantidades como texto). */
final class WorkOrdersJson
{
    /** @return array<string, mixed> */
    public static function workOrder(WorkOrderView $order): array
    {
        $json = [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status,
            'holdReason' => $order->holdReason,
            'quoteId' => $order->quoteId,
            'quoteNumber' => $order->quoteNumber,
            'customerId' => $order->customerId,
            'customerName' => $order->customerName,
            'vehicleId' => $order->vehicleId,
            'vehicle' => [
                'make' => $order->vehicleMake,
                'model' => $order->vehicleModel,
                'year' => $order->vehicleYear,
                'plate' => $order->vehiclePlate,
            ],
            'receivedAt' => ApiJson::dateTime($order->receivedAt),
            'promisedOn' => $order->promisedOn,
            'deliveredAt' => $order->deliveredAt === null ? null : ApiJson::dateTime($order->deliveredAt),
            'mileage' => $order->mileage,
            'fuelEighths' => $order->fuelEighths,
            'existingDamage' => $order->existingDamage,
            'belongings' => $order->belongings,
            'subtotal' => $order->subtotal,
            'discount' => $order->discount,
            'total' => $order->total,
            'paid' => $order->paid,
            'balance' => $order->balance,
            'atCollaborator' => $order->atCollaborator === null ? null : [
                'assignmentId' => $order->atCollaborator->assignmentId,
                'collaboratorId' => $order->atCollaborator->collaboratorId,
                'contactName' => $order->atCollaborator->contactName,
                'workshopName' => $order->atCollaborator->workshopName,
                'sentOn' => $order->atCollaborator->sentOn,
                'expectedBackOn' => $order->atCollaborator->expectedBackOn,
            ],
            'notes' => $order->notes,
            'version' => $order->version,
            'createdAt' => ApiJson::dateTime($order->createdAt),
            'updatedAt' => ApiJson::dateTime($order->updatedAt),
        ];

        // Partidas solo en el detalle.
        if ($order->items !== null) {
            $json['items'] = array_map(fn (WorkOrderItemView $item): array => [
                'serviceId' => $item->serviceId,
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unitPrice' => $item->unitPrice,
                'amount' => $item->amount,
            ], $order->items);
        }

        return $json;
    }

    /** @return array<string, mixed> */
    public static function statusChange(StatusChangeView $change): array
    {
        return [
            'fromStatus' => $change->fromStatus,
            'toStatus' => $change->toStatus,
            'holdReason' => $change->holdReason,
            'note' => $change->note,
            'visibleToCustomer' => $change->visibleToCustomer,
            'changedAt' => ApiJson::dateTime($change->changedAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function dashboard(DashboardView $dashboard): array
    {
        return [
            'date' => $dashboard->date,
            'inShop' => $dashboard->inShop(),
            'byStatus' => $dashboard->byStatus,
            'onHold' => $dashboard->onHold,
            'overdue' => $dashboard->overdue,
            'dueToday' => $dashboard->dueToday,
            'atCollaborators' => ['vehicles' => $dashboard->vehiclesOut, 'late' => $dashboard->vehiclesOutLate],
            'receivable' => self::balance($dashboard->receivable),
            'deliveredOwing' => self::balance($dashboard->deliveredOwing),
        ];
    }

    /** @return array{amount: string, orders: int} */
    private static function balance(OutstandingBalance $balance): array
    {
        return ['amount' => $balance->amount, 'orders' => $balance->orders];
    }
}
