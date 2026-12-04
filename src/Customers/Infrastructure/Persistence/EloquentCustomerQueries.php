<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure\Persistence;

use Illuminate\Contracts\Database\Query\Builder;
use Workshop\Customers\Application\Queries\CustomerQueries;
use Workshop\Customers\Application\Queries\CustomerSearch;
use Workshop\Customers\Application\Queries\CustomerSortField;
use Workshop\Customers\Application\Queries\CustomerView;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Infrastructure\Persistence\LikePattern;

/** Adaptador de lectura de clientes. */
final class EloquentCustomerQueries implements CustomerQueries
{
    public function search(CustomerSearch $search): Page
    {
        $query = CustomerRecord::query()->withCount('vehicles');

        if ($search->text !== null) {
            $text = $search->text;
            $digits = preg_replace('/\D/', '', $text) ?? '';

            $query->where(function (Builder $where) use ($text, $digits): void {
                LikePattern::orWhereContains($where, 'name', $text);
                LikePattern::orWhereContains($where, 'email', $text);
                LikePattern::orWhereContains($where, 'tax_id', $text);

                // "222 123-45" encuentra 2221234567: los teléfonos se guardan solo con dígitos.
                if (strlen($digits) >= 3) {
                    LikePattern::orWhereContains($where, 'phone', $digits);
                    LikePattern::orWhereContains($where, 'whatsapp', $digits);
                }
            });
        }

        foreach ($search->sorts as $sort) {
            $column = match ($sort->field) {
                CustomerSortField::Name => 'name',
                CustomerSortField::CreatedAt => 'created_at',
            };
            $query->orderBy($column, $sort->descending ? 'desc' : 'asc');
        }

        // Desempate estable: la paginación no repite ni salta filas.
        $query->orderBy('id');

        $paginator = $query->paginate($search->page->perPage, ['*'], 'page', $search->page->page);

        return new Page(
            array_values(array_map(
                fn (CustomerRecord $record): CustomerView => CustomerViewMapper::toView($record),
                $paginator->items(),
            )),
            $paginator->total(),
            $search->page,
        );
    }

    public function find(CustomerId $id, bool $withVehicles = false): ?CustomerView
    {
        $query = CustomerRecord::query()->withCount('vehicles');

        if ($withVehicles) {
            $query->with(['vehicles' => fn ($vehicles) => $vehicles->orderBy('created_at')->orderBy('id')]);
        }

        $record = $query->find($id->toString());

        return $record === null ? null : CustomerViewMapper::toView($record, $withVehicles);
    }
}
