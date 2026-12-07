<?php

declare(strict_types=1);

namespace Workshop\Portal\Application\Queries;

use DateTimeImmutable;

/** Un paso del historial; la nota solo si el taller la marcó para el cliente. */
final readonly class PortalStageView
{
    public function __construct(
        public string $status,
        public ?string $holdReason,
        public ?string $note,
        public DateTimeImmutable $at,
    ) {}
}
