<?php

declare(strict_types=1);

namespace Workshop\Customers\Application\Queries;

use DateTimeImmutable;

/** Vehículo para mostrar, con el nombre de su dueño. */
final readonly class VehicleView
{
    public function __construct(
        public string $id,
        public string $customerId,
        public string $customerName,
        public string $make,
        public string $model,
        public ?int $year,
        public ?string $color,
        public ?string $paintCode,
        public ?string $plate,
        public ?string $vin,
        public ?string $notes,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}
}
