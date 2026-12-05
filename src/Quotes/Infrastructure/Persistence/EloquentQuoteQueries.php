<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Persistence;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Workshop\Quotes\Application\Queries\QuoteDecisionView;
use Workshop\Quotes\Application\Queries\QuoteItemView;
use Workshop\Quotes\Application\Queries\QuoteQueries;
use Workshop\Quotes\Application\Queries\QuoteSearch;
use Workshop\Quotes\Application\Queries\QuoteSortField;
use Workshop\Quotes\Application\Queries\QuoteView;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Infrastructure\Persistence\LikePattern;

/**
 * Adaptador de lectura. Une cliente y vehículo con JOIN sobre sus tablas
 * (sin pasar por los modelos de otro módulo) e incluye los dados de baja:
 * la cotización es historial.
 */
final class EloquentQuoteQueries implements QuoteQueries
{
    public function search(QuoteSearch $search): Page
    {
        $query = $this->query();

        if ($search->status !== null) {
            $query->where('quotes.status', $search->status->value);
        }

        if ($search->customerId !== null) {
            $query->where('quotes.customer_id', $search->customerId->toString());
        }

        if ($search->vehicleId !== null) {
            $query->where('quotes.vehicle_id', $search->vehicleId->toString());
        }

        if ($search->text !== null) {
            $text = $search->text;
            // Las placas se guardan sin espacios ni guiones: "TNM-12-34" encuentra TNM1234.
            $compact = mb_strtoupper(preg_replace('/[\s\-]/', '', $text) ?? '');

            $query->where(function (Builder $where) use ($text, $compact): void {
                LikePattern::orWhereContains($where, 'quotes.number', $text);
                LikePattern::orWhereContains($where, 'customers.name', $text);

                if ($compact !== '') {
                    LikePattern::orWhereContains($where, 'vehicles.plate', $compact);
                }
            });
        }

        foreach ($search->sorts as $sort) {
            $column = match ($sort->field) {
                QuoteSortField::CreatedAt => 'quotes.created_at',
                QuoteSortField::IssuedOn => 'quotes.issued_on',
                QuoteSortField::Number => 'quotes.number',
                QuoteSortField::Total => 'quotes.total',
            };
            $query->orderBy($column, $sort->descending ? 'desc' : 'asc');
        }

        // Desempate estable: la paginación no repite ni salta filas.
        $query->orderBy('quotes.id');

        $paginator = $query->paginate($search->page->perPage, ['*'], 'page', $search->page->page);

        return new Page(
            array_values(array_map(fn (QuoteRecord $record): QuoteView => $this->toView($record), $paginator->items())),
            $paginator->total(),
            $search->page,
        );
    }

    public function find(QuoteId $id): ?QuoteView
    {
        // La orden que salió de la cotización: lectura plana de su tabla, como cliente y vehículo.
        $record = $this->query()
            ->leftJoin('work_orders', 'work_orders.quote_id', '=', 'quotes.id')
            ->addSelect(['work_orders.id as work_order_id', 'work_orders.number as work_order_number'])
            ->with(['items', 'decision'])
            ->where('quotes.id', $id->toString())
            ->first();

        return $record === null ? null : $this->toView($record, withItems: true);
    }

    /** @return EloquentBuilder<QuoteRecord> */
    private function query(): EloquentBuilder
    {
        return QuoteRecord::query()
            ->join('customers', 'customers.id', '=', 'quotes.customer_id')
            ->join('vehicles', 'vehicles.id', '=', 'quotes.vehicle_id')
            ->select([
                'quotes.*',
                'customers.name as customer_name',
                'vehicles.make as vehicle_make',
                'vehicles.model as vehicle_model',
                'vehicles.year as vehicle_year',
                'vehicles.plate as vehicle_plate',
            ]);
    }

    private function toView(QuoteRecord $record, bool $withItems = false): QuoteView
    {
        return new QuoteView(
            id: $record->id,
            number: $record->number,
            status: $record->status,
            customerId: $record->customer_id,
            customerName: $record->customer_name ?? '',
            vehicleId: $record->vehicle_id,
            vehicleMake: $record->vehicle_make ?? '',
            vehicleModel: $record->vehicle_model ?? '',
            vehicleYear: $record->vehicle_year,
            vehiclePlate: $record->vehicle_plate,
            issuedOn: $record->issued_on,
            validUntil: $record->valid_until,
            subtotal: $record->subtotal,
            discount: $record->discount,
            total: $record->total,
            notes: $record->notes,
            internalNotes: $record->internal_notes,
            version: $record->version,
            sentAt: $record->sent_at?->toDateTimeImmutable(),
            decidedAt: $record->decided_at?->toDateTimeImmutable(),
            createdAt: $record->created_at->toDateTimeImmutable(),
            updatedAt: $record->updated_at->toDateTimeImmutable(),
            items: $withItems
                ? array_values($record->items->map(fn (QuoteItemRecord $item): QuoteItemView => new QuoteItemView(
                    serviceId: $item->service_id,
                    description: $item->description,
                    quantity: $item->quantity,
                    unitPrice: $item->unit_price,
                    amount: $item->amount,
                ))->all())
                : null,
            decision: $withItems && $record->decision !== null ? new QuoteDecisionView(
                decision: $record->decision->decision,
                channel: $record->decision->channel,
                reason: $record->decision->reason,
                quoteVersion: $record->decision->quote_version,
                decidedAt: $record->decision->decided_at->toDateTimeImmutable(),
            ) : null,
            workOrderId: $withItems ? $record->work_order_id : null,
            workOrderNumber: $withItems ? $record->work_order_number : null,
        );
    }
}
