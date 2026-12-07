<?php

declare(strict_types=1);

namespace Workshop\Portal\Application\Queries;

use DateTimeImmutable;

/** Un link del portal como lo ve el taller (nunca con su token). */
final readonly class PortalLinkView
{
    public function __construct(
        public string $id,
        public ?string $quoteId,
        public ?string $workOrderId,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $lastUsedAt,
        public ?DateTimeImmutable $revokedAt,
        public ?DateTimeImmutable $expiresAt,
        public bool $active,
    ) {}
}
