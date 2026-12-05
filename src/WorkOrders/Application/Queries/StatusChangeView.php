<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application\Queries;

use DateTimeImmutable;

/** Un paso del historial de etapas. */
final readonly class StatusChangeView
{
    public function __construct(
        public ?string $fromStatus,
        public string $toStatus,
        public ?string $holdReason,
        public ?string $note,
        public bool $visibleToCustomer,
        public DateTimeImmutable $changedAt,
    ) {}
}
