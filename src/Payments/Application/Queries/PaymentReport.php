<?php

declare(strict_types=1);

namespace Workshop\Payments\Application\Queries;

use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\TaxRate;

/**
 * Ingresos de un mes. Los totales son la suma de cada columna, así la hoja
 * de la contadora cuadra centavo por centavo.
 */
final readonly class PaymentReport
{
    /** @param  list<PaymentReportLine>  $lines */
    public function __construct(
        public ReportMonth $month,
        public TaxRate $taxRate,
        public array $lines,
        public Money $total,
        public Money $base,
        public Money $tax,
    ) {}
}
