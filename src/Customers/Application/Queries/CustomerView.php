<?php

declare(strict_types=1);

namespace Workshop\Customers\Application\Queries;

use DateTimeImmutable;

/** Cliente para mostrar: datos planos, listos para la API. */
final readonly class CustomerView
{
    /** @param  list<VehicleView>|null  $vehicles  null si no se pidieron */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $phone,
        public ?string $whatsapp,
        public ?string $email,
        public ?string $notes,
        public ?string $taxId,
        public ?string $legalName,
        public ?string $taxRegime,
        public ?string $taxZip,
        public ?string $cfdiUse,
        public int $vehicleCount,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?array $vehicles = null,
    ) {}
}
