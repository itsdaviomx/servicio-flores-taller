<?php

declare(strict_types=1);

namespace Workshop\Audit\Infrastructure\Http\V1;

use Workshop\Audit\Application\Queries\AuditLogView;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Infrastructure\Http\ApiJson;

/** Forma JSON de la bitácora (docs/api.md). */
final class AuditJson
{
    /** @return array<string, mixed> */
    public static function entry(AuditLogView $entry): array
    {
        return [
            'id' => $entry->id,
            'entity' => $entry->entity,
            'entityId' => $entry->entityId,
            'action' => $entry->action,
            'subject' => $entry->subject,
            'actor' => ['type' => $entry->actor, 'name' => $entry->userName],
            'workOrder' => $entry->workOrderId === null ? null : ['id' => $entry->workOrderId, 'number' => $entry->workOrderNumber],
            'quote' => $entry->quoteId === null ? null : ['id' => $entry->quoteId, 'number' => $entry->quoteNumber],
            'changes' => array_map(
                static fn (AuditChange $change): array => ['field' => $change->field, 'from' => $change->from, 'to' => $change->to],
                $entry->changes,
            ),
            'correlationId' => $entry->correlationId,
            'createdAt' => ApiJson::dateTime($entry->createdAt),
        ];
    }
}
