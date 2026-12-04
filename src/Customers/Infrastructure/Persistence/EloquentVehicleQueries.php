<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure\Persistence;

use Illuminate\Contracts\Database\Query\Builder;
use Workshop\Customers\Application\Queries\VehicleQueries;
use Workshop\Customers\Application\Queries\VehicleSearch;
use Workshop\Customers\Application\Queries\VehicleSortField;
use Workshop\Customers\Application\Queries\VehicleView;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Infrastructure\Persistence\LikePattern;

/** Adaptador de lectura de vehículos. */
final class EloquentVehicleQueries implements VehicleQueries
{
    public function search(VehicleSearch $search): Page
    {
        $query = VehicleRecord::query()->with('customer');

        if ($search->customerId !== null) {
            $query->where('customer_id', $search->customerId->toString());
        }

        if ($search->text !== null) {
            $text = $search->text;
            // Las placas se guardan sin espacios ni guiones: "TNM-12-34" encuentra TNM1234.
            $compact = mb_strtoupper(preg_replace('/[\s\-]/', '', $text) ?? '');

            $query->where(function (Builder $where) use ($text, $compact): void {
                LikePattern::orWhereContains($where, 'make', $text);
                LikePattern::orWhereContains($where, 'model', $text);
                LikePattern::orWhereContains($where, 'paint_code', $text);

                if ($compact !== '') {
                    LikePattern::orWhereContains($where, 'plate', $compact);
                    LikePattern::orWhereContains($where, 'vin', $compact);
                }
            });
        }

        foreach ($search->sorts as $sort) {
            $column = match ($sort->field) {
                VehicleSortField::Make => 'make',
                VehicleSortField::Year => 'year',
                VehicleSortField::CreatedAt => 'created_at',
            };
            $query->orderBy($column, $sort->descending ? 'desc' : 'asc');
        }

        $query->orderBy('id');

        $paginator = $query->paginate($search->page->perPage, ['*'], 'page', $search->page->page);

        return new Page(
            array_values(array_map($this->toView(...), $paginator->items())),
            $paginator->total(),
            $search->page,
        );
    }

    public function find(VehicleId $id): ?VehicleView
    {
        $record = VehicleRecord::query()->with('customer')->find($id->toString());

        return $record === null ? null : $this->toView($record);
    }

    private function toView(VehicleRecord $record): VehicleView
    {
        return CustomerViewMapper::toVehicleView($record, $record->customer->name ?? '');
    }
}
