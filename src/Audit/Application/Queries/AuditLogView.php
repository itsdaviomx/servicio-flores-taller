<?php

declare(strict_types=1);

namespace Workshop\Audit\Application\Queries;

use DateTimeImmutable;
use Workshop\Shared\Application\AuditChange;

/** Un renglón de la bitácora, con el nombre de quién lo hizo y los folios. */
final readonly class AuditLogView
{
    /**
     * @param  'user'|'portal'|'system'  $actor
     * @param  list<AuditChange>  $changes
     */
    public function __construct(
        public int $id,
        public string $entity,
        public string $entityId,
        public string $action,
        public ?string $subject,
        public array $changes,
        public string $actor,
        public ?string $userName,
        public ?string $workOrderId,
        public ?string $workOrderNumber,
        public ?string $quoteId,
        public ?string $quoteNumber,
        public ?string $correlationId,
        public DateTimeImmutable $createdAt,
    ) {}
}
