<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Http\V1;

use Workshop\Portal\Application\Queries\PortalItemView;
use Workshop\Portal\Application\Queries\PortalJobView;
use Workshop\Portal\Application\Queries\PortalLinkView;
use Workshop\Portal\Application\Queries\PortalOrderView;
use Workshop\Portal\Application\Queries\PortalPhotoView;
use Workshop\Portal\Application\Queries\PortalQuoteView;
use Workshop\Portal\Application\Queries\PortalStageView;
use Workshop\Shared\Infrastructure\Http\ApiJson;

/** Traducción de las vistas del portal al contrato JSON (camelCase). */
final class PortalJson
{
    /** @return array<string, mixed> */
    public static function link(PortalLinkView $link): array
    {
        return [
            'id' => $link->id,
            'quoteId' => $link->quoteId,
            'workOrderId' => $link->workOrderId,
            'active' => $link->active,
            'createdAt' => ApiJson::dateTime($link->createdAt),
            'lastUsedAt' => $link->lastUsedAt === null ? null : ApiJson::dateTime($link->lastUsedAt),
            'revokedAt' => $link->revokedAt === null ? null : ApiJson::dateTime($link->revokedAt),
            'expiresAt' => $link->expiresAt === null ? null : ApiJson::dateTime($link->expiresAt),
        ];
    }

    /**
     * @param  array{name: string, phone: string|null}  $workshop
     * @return array<string, mixed>
     */
    public static function job(PortalJobView $job, array $workshop): array
    {
        return [
            'workshop' => $workshop,
            'customerName' => $job->customerName,
            'vehicle' => [
                'make' => $job->vehicleMake,
                'model' => $job->vehicleModel,
                'year' => $job->vehicleYear,
                'color' => $job->vehicleColor,
                'plate' => $job->vehiclePlate,
            ],
            'quote' => $job->quote === null ? null : self::quote($job->quote),
            'workOrder' => $job->workOrder === null ? null : self::order($job->workOrder),
            'photos' => array_map(self::photo(...), $job->photos),
            'expiresAt' => $job->expiresAt === null ? null : ApiJson::dateTime($job->expiresAt),
        ];
    }

    /** @return array<string, mixed> */
    private static function quote(PortalQuoteView $quote): array
    {
        return [
            'number' => $quote->number,
            'status' => $quote->status,
            'issuedOn' => $quote->issuedOn,
            'validUntil' => $quote->validUntil,
            'items' => array_map(self::item(...), $quote->items),
            'subtotal' => $quote->subtotal,
            'discount' => $quote->discount,
            'total' => $quote->total,
            'notes' => $quote->notes,
            'version' => $quote->version,
            'decision' => $quote->decision,
            'decidedAt' => $quote->decidedAt === null ? null : ApiJson::dateTime($quote->decidedAt),
        ];
    }

    /** @return array<string, mixed> */
    private static function order(PortalOrderView $order): array
    {
        return [
            'number' => $order->number,
            'status' => $order->status,
            'holdReason' => $order->holdReason,
            'receivedAt' => ApiJson::dateTime($order->receivedAt),
            'promisedOn' => $order->promisedOn,
            'deliveredAt' => $order->deliveredAt === null ? null : ApiJson::dateTime($order->deliveredAt),
            'items' => array_map(self::item(...), $order->items),
            'subtotal' => $order->subtotal,
            'discount' => $order->discount,
            'total' => $order->total,
            'paid' => $order->paid,
            'balance' => $order->balance,
            'history' => array_map(fn (PortalStageView $stage): array => [
                'status' => $stage->status,
                'holdReason' => $stage->holdReason,
                'note' => $stage->note,
                'at' => ApiJson::dateTime($stage->at),
            ], $order->history),
        ];
    }

    /** @return array<string, string> */
    private static function item(PortalItemView $item): array
    {
        return [
            'description' => $item->description,
            'quantity' => $item->quantity,
            'unitPrice' => $item->unitPrice,
            'amount' => $item->amount,
        ];
    }

    /** @return array<string, mixed> */
    private static function photo(PortalPhotoView $photo): array
    {
        return [
            'id' => $photo->id,
            'kind' => $photo->kind,
            'width' => $photo->width,
            'height' => $photo->height,
            'takenAt' => ApiJson::dateTime($photo->takenAt),
        ];
    }
}
