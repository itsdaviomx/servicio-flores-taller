<?php

declare(strict_types=1);

namespace Workshop\Audit\Infrastructure\Persistence;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditEntry;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Infrastructure\Http\Middleware\AssignCorrelationId;

/**
 * Guarda la bitácora en `audit_logs`. Quién hizo el cambio sale de la
 * petición en curso: el cliente si entró por el portal, el usuario con
 * sesión, o el sistema si no hay ninguno (consola).
 */
final readonly class DatabaseAuditTrail implements AuditTrail
{
    public function __construct(private Clock $clock) {}

    public function record(AuditEntry $entry): void
    {
        $request = request();
        [$actor, $userId] = self::actor($request);
        $correlationId = $request->attributes->get(AssignCorrelationId::ATTRIBUTE);

        $record = new AuditLogRecord;
        $record->actor = $actor;
        $record->user_id = $userId;
        $record->entity = $entry->entity->value;
        $record->entity_id = $entry->entityId;
        $record->action = $entry->action->value;
        $record->subject = $entry->subject === null ? null : mb_substr($entry->subject, 0, 200);
        $record->work_order_id = $entry->workOrderId;
        $record->quote_id = $entry->quoteId;
        $record->changes = $entry->changes === [] ? null : array_map(
            static fn (AuditChange $change): array => ['field' => $change->field, 'from' => $change->from, 'to' => $change->to],
            $entry->changes,
        );
        $record->correlation_id = is_string($correlationId) ? $correlationId : null;
        // La base guarda en UTC, como la aplicación.
        $record->created_at = Carbon::instance($this->clock->now())->utc();
        $record->save();
    }

    /** @return array{string, int|null} el tipo de actor y, si es alguien del taller, su id */
    private static function actor(Request $request): array
    {
        if ($request->routeIs('api.v1.portal.*')) {
            return ['portal', null];
        }

        $id = $request->user()?->getAuthIdentifier();

        return is_int($id) ? ['user', $id] : ['system', null];
    }
}
