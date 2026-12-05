<?php

declare(strict_types=1);

namespace Workshop\Payments\Application\Queries;

use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\TaxRate;

/**
 * Lo cobrado en un mes, pago por pago, con el IVA desglosado: los precios
 * se capturan con IVA incluido y la contadora necesita base e IVA de lo que
 * efectivamente entró.
 */
final readonly class MonthlyPaymentReport
{
    public function __construct(
        private PaymentQueries $payments,
        private TaxRate $taxRate,
    ) {}

    public function handle(ReportMonth $month): PaymentReport
    {
        $lines = [];
        $total = $base = $tax = Money::zero();

        foreach ($this->payments->paidIn($month) as $payment) {
            $amount = Money::fromDecimal($payment->amount);
            $split = $this->taxRate->split($amount);
            $lines[] = new PaymentReportLine($payment, $amount, $split->base, $split->tax);
            $total = $total->add($amount);
            $base = $base->add($split->base);
            $tax = $tax->add($split->tax);
        }

        return new PaymentReport($month, $this->taxRate, $lines, $total, $base, $tax);
    }
}
