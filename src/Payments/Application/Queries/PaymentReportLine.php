<?php

declare(strict_types=1);

namespace Workshop\Payments\Application\Queries;

use Workshop\Shared\Domain\Money;

/** Un pago del reporte con su monto separado en base e IVA. */
final readonly class PaymentReportLine
{
    public function __construct(
        public ReportedPayment $payment,
        public Money $amount,
        public Money $base,
        public Money $tax,
    ) {}
}
