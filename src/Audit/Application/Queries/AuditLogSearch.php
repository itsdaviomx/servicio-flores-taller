<?php

declare(strict_types=1);

namespace Workshop\Audit\Application\Queries;

use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Domain\CalendarDate;

/** Qué renglones de la bitácora se piden. Los filtros se suman (y). */
final readonly class AuditLogSearch
{
    /**
     * @param  list<AuditEntity>  $entities  vacío: de todo tipo
     * @param  CalendarDate|null  $from  desde ese día, en la zona del taller
     * @param  CalendarDate|null  $to  hasta ese día, incluido
     */
    public function __construct(
        public PageRequest $page,
        public array $entities = [],
        public ?string $entityId = null,
        public ?string $workOrderId = null,
        public ?string $quoteId = null,
        public ?CalendarDate $from = null,
        public ?CalendarDate $to = null,
        public bool $newestFirst = true,
    ) {}
}
