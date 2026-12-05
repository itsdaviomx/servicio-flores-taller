<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application\Queries;

use DateTimeImmutable;

/**
 * Cotización para mostrar, con el nombre del cliente y los datos del
 * vehículo (aunque hoy estén dados de baja: es historial).
 */
final readonly class QuoteView
{
    /**
     * @param  list<QuoteItemView>|null  $items  solo en el detalle
     * @param  QuoteDecisionView|null  $decision  solo en el detalle, si ya se decidió
     * @param  string|null  $workOrderId  solo en el detalle, si ya se convirtió en orden
     */
    public function __construct(
        public string $id,
        public ?string $number,
        public string $status,
        public string $customerId,
        public string $customerName,
        public string $vehicleId,
        public string $vehicleMake,
        public string $vehicleModel,
        public ?int $vehicleYear,
        public ?string $vehiclePlate,
        public string $issuedOn,
        public ?string $validUntil,
        public string $subtotal,
        public string $discount,
        public string $total,
        public ?string $notes,
        public ?string $internalNotes,
        public int $version,
        public ?DateTimeImmutable $sentAt,
        public ?DateTimeImmutable $decidedAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?array $items = null,
        public ?QuoteDecisionView $decision = null,
        public ?string $workOrderId = null,
        public ?string $workOrderNumber = null,
    ) {}
}
