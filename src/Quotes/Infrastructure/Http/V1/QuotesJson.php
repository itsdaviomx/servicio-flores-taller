<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Http\V1;

use Workshop\Quotes\Application\Queries\QuoteItemView;
use Workshop\Quotes\Application\Queries\QuoteView;
use Workshop\Shared\Infrastructure\Http\ApiJson;

/** Contrato JSON de salida del módulo (camelCase; dinero y cantidades como texto). */
final class QuotesJson
{
    /** @return array<string, mixed> */
    public static function quote(QuoteView $quote): array
    {
        $json = [
            'id' => $quote->id,
            'number' => $quote->number,
            'status' => $quote->status,
            'customerId' => $quote->customerId,
            'customerName' => $quote->customerName,
            'vehicleId' => $quote->vehicleId,
            'vehicle' => [
                'make' => $quote->vehicleMake,
                'model' => $quote->vehicleModel,
                'year' => $quote->vehicleYear,
                'plate' => $quote->vehiclePlate,
            ],
            'issuedOn' => $quote->issuedOn,
            'validUntil' => $quote->validUntil,
            'subtotal' => $quote->subtotal,
            'discount' => $quote->discount,
            'total' => $quote->total,
            'notes' => $quote->notes,
            'internalNotes' => $quote->internalNotes,
            'version' => $quote->version,
            'sentAt' => $quote->sentAt === null ? null : ApiJson::dateTime($quote->sentAt),
            'decidedAt' => $quote->decidedAt === null ? null : ApiJson::dateTime($quote->decidedAt),
            'createdAt' => ApiJson::dateTime($quote->createdAt),
            'updatedAt' => ApiJson::dateTime($quote->updatedAt),
        ];

        // Partidas, decisión y orden solo en el detalle.
        if ($quote->items !== null) {
            $json['items'] = array_map(fn (QuoteItemView $item): array => [
                'serviceId' => $item->serviceId,
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unitPrice' => $item->unitPrice,
                'amount' => $item->amount,
            ], $quote->items);
            $json['decision'] = $quote->decision === null ? null : [
                'decision' => $quote->decision->decision,
                'channel' => $quote->decision->channel,
                'reason' => $quote->decision->reason,
                'quoteVersion' => $quote->decision->quoteVersion,
                'decidedAt' => ApiJson::dateTime($quote->decision->decidedAt),
            ];
            $json['workOrder'] = $quote->workOrderId === null ? null : [
                'id' => $quote->workOrderId,
                'number' => $quote->workOrderNumber,
            ];
        }

        return $json;
    }
}
