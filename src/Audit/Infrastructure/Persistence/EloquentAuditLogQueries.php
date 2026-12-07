<?php

declare(strict_types=1);

namespace Workshop\Audit\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;
use UnexpectedValueException;
use Workshop\Audit\Application\Queries\AuditLogQueries;
use Workshop\Audit\Application\Queries\AuditLogSearch;
use Workshop\Audit\Application\Queries\AuditLogView;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Domain\CalendarDate;

/**
 * La bitácora con el nombre de quién hizo cada cambio y los folios de la
 * orden y la cotización (también si ya se borraron).
 */
final readonly class EloquentAuditLogQueries implements AuditLogQueries
{
    /** @param  string  $timezone  la del taller: los filtros por día son días del taller */
    public function __construct(private string $timezone) {}

    public function search(AuditLogSearch $search): Page
    {
        $direction = $search->newestFirst ? 'desc' : 'asc';
        $query = DB::table('audit_logs')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->leftJoin('work_orders', 'work_orders.id', '=', 'audit_logs.work_order_id')
            ->leftJoin('quotes', 'quotes.id', '=', 'audit_logs.quote_id')
            ->select([
                'audit_logs.*',
                'users.name as user_name',
                'work_orders.number as work_order_number',
                'quotes.number as quote_number',
            ]);

        if ($search->entities !== []) {
            $query->whereIn('audit_logs.entity', array_map(static fn (AuditEntity $entity): string => $entity->value, $search->entities));
        }

        if ($search->entityId !== null) {
            $query->where('audit_logs.entity_id', $search->entityId);
        }

        if ($search->workOrderId !== null) {
            $query->where('audit_logs.work_order_id', $search->workOrderId);
        }

        if ($search->quoteId !== null) {
            $query->where('audit_logs.quote_id', $search->quoteId);
        }

        if ($search->from !== null) {
            $query->where('audit_logs.created_at', '>=', $this->startOf($search->from));
        }

        if ($search->to !== null) {
            $query->where('audit_logs.created_at', '<', $this->startOf($search->to)->addDay());
        }

        $paginator = $query
            ->orderBy('audit_logs.id', $direction)
            ->paginate($search->page->perPage, ['*'], 'page', $search->page->page);

        return new Page(
            array_values(array_map(static fn (mixed $row): AuditLogView => self::toView($row), $paginator->items())),
            $paginator->total(),
            $search->page,
        );
    }

    /** Las 00:00 de ese día en la zona del taller, en UTC como la base. */
    private function startOf(CalendarDate $day): Carbon
    {
        return Carbon::parse($day->toString(), $this->timezone)->startOfDay()->utc();
    }

    private static function toView(mixed $row): AuditLogView
    {
        assert($row instanceof stdClass);

        /** @var list<array{field: string, from: string|null, to: string|null}> $changes */
        $changes = is_string($row->changes) ? json_decode($row->changes, true, flags: JSON_THROW_ON_ERROR) : [];

        return new AuditLogView(
            id: is_numeric($row->id) ? (int) $row->id : throw new UnexpectedValueException('audit_logs.id'),
            entity: self::text($row->entity),
            entityId: self::text($row->entity_id),
            action: self::text($row->action),
            subject: self::nullableString($row->subject),
            changes: array_map(
                static fn (array $change): AuditChange => new AuditChange($change['field'], $change['from'], $change['to']),
                $changes,
            ),
            actor: match ($row->actor) {
                'user' => 'user',
                'portal' => 'portal',
                default => 'system',
            },
            userName: self::nullableString($row->user_name),
            workOrderId: self::nullableString($row->work_order_id),
            workOrderNumber: self::nullableString($row->work_order_number),
            quoteId: self::nullableString($row->quote_id),
            quoteNumber: self::nullableString($row->quote_number),
            correlationId: self::nullableString($row->correlation_id),
            // La base guarda en UTC.
            createdAt: new DateTimeImmutable(self::text($row->created_at), new DateTimeZone('UTC')),
        );
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : throw new UnexpectedValueException('Falta un dato en audit_logs.');
    }

    private static function nullableString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
