<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application\Queries;

use DateTimeImmutable;

/** Colaborador para mostrar, con cuántos trabajos tiene abiertos. */
final readonly class CollaboratorView
{
    public function __construct(
        public string $id,
        public string $contactName,
        public ?string $workshopName,
        public string $specialty,
        public ?string $phone,
        public ?string $whatsapp,
        public ?string $address,
        public ?string $mapsUrl,
        public ?string $notes,
        public bool $active,
        public int $openAssignments,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}
}
