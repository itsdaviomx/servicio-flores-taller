<?php

declare(strict_types=1);

namespace Workshop\Payments\Infrastructure\Http\V1;

use RuntimeException;
use Workshop\Payments\Application\Queries\PaymentReport;
use Workshop\Payments\Application\Queries\PaymentReportLine;
use Workshop\Payments\Domain\PaymentMethod;

/**
 * El reporte de pagos como CSV para abrirse en Excel: UTF-8 con BOM (para
 * que respete los acentos), encabezados en español, importes sin separador
 * de miles y una fila por pago. Sin fila de totales: la hoja los suma.
 */
final class PaymentReportCsv
{
    private const HEADERS = [
        'Fecha', 'Folio', 'Cliente', 'RFC', 'Vehículo', 'Forma de pago',
        'Anticipo', 'Facturado', 'Folio de factura', 'Monto', 'Base', 'IVA',
    ];

    public static function filename(PaymentReport $report): string
    {
        return sprintf('pagos-%s.csv', $report->month->toString());
    }

    public static function render(PaymentReport $report): string
    {
        $stream = fopen('php://temp', 'r+') ?: throw new RuntimeException('No se pudo armar el CSV.');
        fwrite($stream, "\u{FEFF}");
        self::row($stream, self::HEADERS);

        foreach ($report->lines as $line) {
            self::row($stream, self::cells($line));
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return $csv === false ? throw new RuntimeException('No se pudo armar el CSV.') : $csv;
    }

    /** @return list<string> */
    private static function cells(PaymentReportLine $line): array
    {
        $payment = $line->payment;
        $vehicle = trim(implode(' ', array_filter([$payment->vehicleMake, $payment->vehicleModel, (string) $payment->vehicleYear])));

        return [
            $payment->paidOn,
            $payment->workOrderNumber,
            self::text($payment->customerName),
            self::text($payment->customerTaxId ?? ''),
            self::text($payment->vehiclePlate === null ? $vehicle : "{$vehicle} · {$payment->vehiclePlate}"),
            PaymentMethod::from($payment->method)->label(),
            $payment->isDeposit ? 'Sí' : 'No',
            $payment->invoiced ? 'Sí' : 'No',
            self::text($payment->invoiceNumber ?? ''),
            $line->amount->toDecimal(),
            $line->base->toDecimal(),
            $line->tax->toDecimal(),
        ];
    }

    /**
     * Texto capturado por personas: si empieza como fórmula (=, +, -, @),
     * Excel la ejecutaría al abrir el archivo. Un apóstrofo la deja como texto.
     */
    private static function text(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'{$value}" : $value;
    }

    /**
     * @param  resource  $stream
     * @param  list<string>  $cells
     */
    private static function row($stream, array $cells): void
    {
        fputcsv($stream, $cells, ',', '"', '', "\r\n");
    }
}
