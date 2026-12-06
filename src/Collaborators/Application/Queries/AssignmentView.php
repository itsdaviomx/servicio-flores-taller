<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application\Queries;

use DateTimeImmutable;

/**
 * Asignación para mostrar, con su orden, el cliente, el vehículo y el
 * colaborador (aunque hoy esté dado de baja: es historial).
 */
final readonly class AssignmentView
{
    public function __construct(
        public string $id,
        public string $workOrderId,
        public string $workOrderNumber,
        public string $workOrderStatus,
        public string $customerName,
        public string $vehicleMake,
        public string $vehicleModel,
        public ?int $vehicleYear,
        public ?string $vehiclePlate,
        public string $collaboratorId,
        public string $collaboratorContactName,
        public ?string $collaboratorWorkshopName,
        public string $collaboratorSpecialty,
        public ?string $collaboratorPhone,
        public ?string $collaboratorWhatsapp,
        public string $scope,
        public string $vehicleLocation,
        public string $status,
        public string $sentOn,
        public ?string $expectedBackOn,
        public ?string $finishedOn,
        /** Costo interno con IVA, texto decimal ("2500.00"), o null. */
        public ?string $agreedCost,
        public ?string $notes,
        public ?DateTimeImmutable $cancelledAt,
        public ?string $cancellationReason,
        public int $version,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}
}
