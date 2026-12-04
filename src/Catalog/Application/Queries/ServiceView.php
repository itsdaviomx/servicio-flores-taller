<?php

declare(strict_types=1);

namespace Workshop\Catalog\Application\Queries;

use DateTimeImmutable;

/** Servicio para mostrar: datos planos, listos para la API. */
final readonly class ServiceView
{
    public function __construct(
        public string $id,
        public string $name,
        public string $category,
        /** Importe con IVA como texto decimal ("1250.00"), o null. */
        public ?string $referencePrice,
        public int $sortOrder,
        public bool $active,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}
}
