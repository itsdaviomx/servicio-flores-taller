<?php

declare(strict_types=1);

namespace Workshop\Catalog\Infrastructure\Persistence;

use Illuminate\Contracts\Database\Query\Builder;
use Workshop\Catalog\Application\Queries\ServiceQueries;
use Workshop\Catalog\Application\Queries\ServiceSearch;
use Workshop\Catalog\Application\Queries\ServiceSortField;
use Workshop\Catalog\Application\Queries\ServiceView;
use Workshop\Catalog\Domain\ServiceId;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Infrastructure\Persistence\LikePattern;

/** Adaptador de lectura del catálogo. */
final class EloquentServiceQueries implements ServiceQueries
{
    public function search(ServiceSearch $search): Page
    {
        $query = ServiceRecord::query();

        if ($search->text !== null) {
            $text = $search->text;

            $query->where(function (Builder $where) use ($text): void {
                LikePattern::orWhereContains($where, 'name', $text);
                LikePattern::orWhereContains($where, 'category', $text);
            });
        }

        if ($search->active !== null) {
            $query->where('active', $search->active);
        }

        foreach ($search->sorts as $sort) {
            $column = match ($sort->field) {
                ServiceSortField::Category => 'category',
                ServiceSortField::SortOrder => 'sort_order',
                ServiceSortField::Name => 'name',
                ServiceSortField::CreatedAt => 'created_at',
            };
            $query->orderBy($column, $sort->descending ? 'desc' : 'asc');
        }

        // Desempate estable: la paginación no repite ni salta filas.
        $query->orderBy('id');

        $paginator = $query->paginate($search->page->perPage, ['*'], 'page', $search->page->page);

        return new Page(
            array_values(array_map(self::toView(...), $paginator->items())),
            $paginator->total(),
            $search->page,
        );
    }

    public function find(ServiceId $id): ?ServiceView
    {
        $record = ServiceRecord::query()->find($id->toString());

        return $record === null ? null : self::toView($record);
    }

    private static function toView(ServiceRecord $record): ServiceView
    {
        return new ServiceView(
            id: $record->id,
            name: $record->name,
            category: $record->category,
            referencePrice: $record->reference_price,
            sortOrder: $record->sort_order,
            active: $record->active,
            createdAt: $record->created_at->toDateTimeImmutable(),
            updatedAt: $record->updated_at->toDateTimeImmutable(),
        );
    }
}
