<?php

declare(strict_types=1);

namespace Workshop\Payments\Infrastructure\Http\V1;

use Workshop\Payments\Application\Queries\PaymentReport;
use Workshop\Payments\Application\Queries\PaymentReportLine;
use Workshop\Payments\Application\Queries\PaymentView;
use Workshop\Shared\Infrastructure\Http\ApiJson;

/** Traduce las vistas de pagos al JSON de la API (camelCase). */
final class PaymentsJson
{
    /** @return array<string, mixed> */
    public static function payment(PaymentView $payment): array
    {
        return [
            'id' => $payment->id,
            'workOrder' => [
                'id' => $payment->workOrderId,
                'number' => $payment->workOrderNumber,
                'total' => $payment->orderTotal,
                'paid' => $payment->orderPaid,
                'balance' => $payment->orderBalance,
            ],
            'amount' => $payment->amount,
            'paidOn' => $payment->paidOn,
            'method' => $payment->method,
            'isDeposit' => $payment->isDeposit,
            'invoiced' => $payment->invoiced,
            'invoiceNumber' => $payment->invoiceNumber,
            'notes' => $payment->notes,
            'cancelledAt' => $payment->cancelledAt === null ? null : ApiJson::dateTime($payment->cancelledAt),
            'cancellationReason' => $payment->cancellationReason,
            'version' => $payment->version,
            'createdAt' => ApiJson::dateTime($payment->createdAt),
            'updatedAt' => ApiJson::dateTime($payment->updatedAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function report(PaymentReport $report): array
    {
        return [
            'month' => $report->month->toString(),
            'taxRate' => $report->taxRate->toString(),
            'count' => count($report->lines),
            'total' => $report->total->toDecimal(),
            'base' => $report->base->toDecimal(),
            'tax' => $report->tax->toDecimal(),
            'payments' => array_map(self::reportLine(...), $report->lines),
        ];
    }

    /** @return array<string, mixed> */
    private static function reportLine(PaymentReportLine $line): array
    {
        $payment = $line->payment;

        return [
            'id' => $payment->id,
            'paidOn' => $payment->paidOn,
            'workOrderId' => $payment->workOrderId,
            'workOrderNumber' => $payment->workOrderNumber,
            'customerName' => $payment->customerName,
            'customerTaxId' => $payment->customerTaxId,
            'vehicle' => [
                'make' => $payment->vehicleMake,
                'model' => $payment->vehicleModel,
                'year' => $payment->vehicleYear,
                'plate' => $payment->vehiclePlate,
            ],
            'method' => $payment->method,
            'isDeposit' => $payment->isDeposit,
            'invoiced' => $payment->invoiced,
            'invoiceNumber' => $payment->invoiceNumber,
            'amount' => $line->amount->toDecimal(),
            'base' => $line->base->toDecimal(),
            'tax' => $line->tax->toDecimal(),
        ];
    }
}
