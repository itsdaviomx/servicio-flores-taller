<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application\Queries;

use DateTimeImmutable;

/**
 * Orden para mostrar, con el folio de su cotización, el nombre del cliente
 * y los datos del vehículo (aunque hoy estén dados de baja: es historial).
 * `paid` suma los pagos no cancelados; `balance` es lo que falta (negativo
 * si se pagó de más). `atCollaborator` dice con quién está el carro si
 * salió del taller.
 */
final readonly class WorkOrderView
{
    /** @param  list<WorkOrderItemView>|null  $items  solo en el detalle */
    public function __construct(
        public string $id,
        public string $number,
        public string $status,
        public ?string $holdReason,
        public ?string $quoteId,
        public ?string $quoteNumber,
        public string $customerId,
        public string $customerName,
        public string $vehicleId,
        public string $vehicleMake,
        public string $vehicleModel,
        public ?int $vehicleYear,
        public ?string $vehiclePlate,
        public DateTimeImmutable $receivedAt,
        public ?string $promisedOn,
        public ?DateTimeImmutable $deliveredAt,
        public ?int $mileage,
        public ?int $fuelEighths,
        public ?string $existingDamage,
        public ?string $belongings,
        public string $subtotal,
        public string $discount,
        public string $total,
        public string $paid,
        public string $balance,
        public ?string $notes,
        public int $version,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?array $items = null,
        public ?OffsiteView $atCollaborator = null,
    ) {}
}
