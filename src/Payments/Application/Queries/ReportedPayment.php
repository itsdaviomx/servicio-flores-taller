<?php

declare(strict_types=1);

namespace Workshop\Payments\Application\Queries;

/** Un renglón del reporte para la contadora: el pago, su orden, el cliente y el carro. */
final readonly class ReportedPayment
{
    public function __construct(
        public string $id,
        public string $paidOn,
        public string $workOrderId,
        public string $workOrderNumber,
        public string $customerName,
        public ?string $customerTaxId,
        public string $vehicleMake,
        public string $vehicleModel,
        public ?int $vehicleYear,
        public ?string $vehiclePlate,
        public string $method,
        public string $amount,
        public bool $isDeposit,
        public bool $invoiced,
        public ?string $invoiceNumber,
    ) {}
}
