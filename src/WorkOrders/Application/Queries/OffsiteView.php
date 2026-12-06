<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application\Queries;

/** El carro de la orden está en el taller de un colaborador, por esta asignación. */
final readonly class OffsiteView
{
    public function __construct(
        public string $assignmentId,
        public string $collaboratorId,
        public string $contactName,
        public ?string $workshopName,
        public string $sentOn,
        public ?string $expectedBackOn,
    ) {}
}
