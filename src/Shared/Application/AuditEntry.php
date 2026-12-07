<?php

declare(strict_types=1);

namespace Workshop\Shared\Application;

/**
 * Un renglón de la bitácora: qué cambió, qué le pasó y los campos que
 * cambiaron. Si es parte de una orden o de una cotización, se anota cuál,
 * para mostrarlo en su sección "Cambios".
 */
final readonly class AuditEntry
{
    /**
     * @param  list<AuditChange>  $changes
     * @param  string|null  $subject  cómo se llama lo que cambió ("Juan Pérez", "COT-0001"), por si después se borra
     */
    public function __construct(
        public AuditEntity $entity,
        public string $entityId,
        public AuditAction $action,
        public array $changes = [],
        public ?string $subject = null,
        public ?string $workOrderId = null,
        public ?string $quoteId = null,
    ) {}
}
