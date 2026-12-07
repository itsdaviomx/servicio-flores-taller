<?php

declare(strict_types=1);

namespace Tests\Support;

use LogicException;
use Workshop\Shared\Application\AuditEntry;
use Workshop\Shared\Application\AuditTrail;

/** Bitácora en memoria: guarda los renglones para revisarlos en la prueba. */
final class MemoryAuditTrail implements AuditTrail
{
    /** @var list<AuditEntry> */
    public array $entries = [];

    public function record(AuditEntry $entry): void
    {
        $this->entries[] = $entry;
    }

    /** El único renglón registrado. */
    public function only(): AuditEntry
    {
        if (count($this->entries) !== 1) {
            throw new LogicException(sprintf('Se esperaba un renglón en la bitácora y hay %d.', count($this->entries)));
        }

        return $this->entries[0];
    }

    /**
     * Los cambios de un renglón como [campo => [antes, después]].
     *
     * @return array<string, array{string|null, string|null}>
     */
    public static function changes(AuditEntry $entry): array
    {
        $changes = [];

        foreach ($entry->changes as $change) {
            $changes[$change->field] = [$change->from, $change->to];
        }

        return $changes;
    }
}
