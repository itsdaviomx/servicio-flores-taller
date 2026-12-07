<?php

declare(strict_types=1);

namespace Workshop\Audit\Infrastructure\Http\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Workshop\Audit\Application\Queries\AuditLogQueries;
use Workshop\Audit\Application\Queries\AuditLogSearch;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\Sort;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Infrastructure\Http\InvalidQueryParameter;
use Workshop\Shared\Infrastructure\Http\ListQuery;
use Workshop\Shared\Infrastructure\Http\PaginatedResponse;

/** `GET /api/v1/audit-logs`: la bitácora, de solo lectura. */
final readonly class AuditLogController
{
    public function __construct(private AuditLogQueries $queries) {}

    public function index(Request $request): JsonResponse
    {
        $list = ListQuery::fromRequest(
            $request,
            AuditLogSortField::class,
            allowedFilters: ['entity', 'entityId', 'workOrderId', 'quoteId', 'from', 'to'],
            defaultSort: [new Sort(AuditLogSortField::CreatedAt, descending: true)],
            searchable: false,
        );
        $filters = $list->filters;
        $from = isset($filters['from']) ? self::dateFilter('from', $filters['from']) : null;
        $to = isset($filters['to']) ? self::dateFilter('to', $filters['to']) : null;

        if ($from !== null && $to !== null && $to->isBefore($from)) {
            throw new InvalidQueryParameter('filter[to]', 'La fecha final no puede ser antes de la inicial.');
        }

        $page = $this->queries->search(new AuditLogSearch(
            page: $list->page,
            entities: isset($filters['entity']) ? self::entityFilter($filters['entity']) : [],
            entityId: isset($filters['entityId']) ? self::idFilter('entityId', $filters['entityId']) : null,
            workOrderId: isset($filters['workOrderId']) ? self::idFilter('workOrderId', $filters['workOrderId']) : null,
            quoteId: isset($filters['quoteId']) ? self::idFilter('quoteId', $filters['quoteId']) : null,
            from: $from,
            to: $to,
            newestFirst: $list->sorts[0]->descending ?? true,
        ));

        return PaginatedResponse::make($page, $request, AuditJson::entry(...));
    }

    /** @return list<AuditEntity> `filter[entity]=customer,vehicle` */
    private static function entityFilter(string $value): array
    {
        $entities = [];

        foreach (explode(',', $value) as $name) {
            $entities[] = AuditEntity::tryFrom(trim($name)) ?? throw new InvalidQueryParameter(
                'filter[entity]',
                sprintf('Usa %s, separados por comas.', implode(', ', array_map(static fn (AuditEntity $entity): string => $entity->value, AuditEntity::cases()))),
            );
        }

        return array_values(array_unique($entities, SORT_REGULAR));
    }

    private static function idFilter(string $name, string $value): string
    {
        if (! Str::isUuid($value)) {
            throw new InvalidQueryParameter("filter[{$name}]", 'Debe ser un identificador (UUID).');
        }

        return strtolower($value);
    }

    private static function dateFilter(string $name, string $value): CalendarDate
    {
        try {
            return CalendarDate::fromString($value);
        } catch (InvalidValue $error) {
            throw new InvalidQueryParameter("filter[{$name}]", $error->getMessage());
        }
    }
}
