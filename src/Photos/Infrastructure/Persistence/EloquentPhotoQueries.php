<?php

declare(strict_types=1);

namespace Workshop\Photos\Infrastructure\Persistence;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Workshop\Photos\Application\Queries\PhotoQueries;
use Workshop\Photos\Application\Queries\PhotoView;
use Workshop\Photos\Domain\PhotoId;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Application\PageRequest;
use Workshop\WorkOrders\Domain\WorkOrderId;

/**
 * Adaptador de lectura. Para saber si la orden o la cotización existen lee
 * sus tablas en plano, sin pasar por el código de esos módulos.
 */
final readonly class EloquentPhotoQueries implements PhotoQueries
{
    public function __construct(private ConnectionInterface $connection) {}

    public function find(PhotoId $id): ?PhotoView
    {
        $record = PhotoRecord::query()->find($id->toString());

        return $record === null ? null : $this->toView($record);
    }

    public function forOrder(WorkOrderId $id, PageRequest $page, bool $newestFirst = false): ?Page
    {
        if (! $this->connection->table('work_orders')->where('id', $id->toString())->exists()) {
            return null;
        }

        return $this->page(PhotoRecord::query()->where('work_order_id', $id->toString()), $page, $newestFirst);
    }

    public function forQuote(QuoteId $id, PageRequest $page, bool $newestFirst = false): ?Page
    {
        if (! $this->connection->table('quotes')->where('id', $id->toString())->whereNull('deleted_at')->exists()) {
            return null;
        }

        return $this->page(PhotoRecord::query()->where('quote_id', $id->toString()), $page, $newestFirst);
    }

    /**
     * @param  Builder<PhotoRecord>  $query
     * @return Page<PhotoView>
     */
    private function page(Builder $query, PageRequest $page, bool $newestFirst): Page
    {
        $direction = $newestFirst ? 'desc' : 'asc';
        $paginator = $query
            ->orderBy('taken_at', $direction)
            // UUIDv7: el id crece con cada subida; desempata en el orden en que llegaron.
            ->orderBy('id', $direction)
            ->paginate($page->perPage, ['*'], 'page', $page->page);

        return new Page(
            array_values(array_map(fn (PhotoRecord $record): PhotoView => $this->toView($record), $paginator->items())),
            $paginator->total(),
            $page,
        );
    }

    private function toView(PhotoRecord $record): PhotoView
    {
        return new PhotoView(
            id: $record->id,
            vehicleId: $record->vehicle_id,
            workOrderId: $record->work_order_id,
            quoteId: $record->quote_id,
            kind: $record->kind,
            width: $record->width,
            height: $record->height,
            bytes: $record->bytes,
            visibleToCustomer: $record->visible_to_customer,
            takenAt: $record->taken_at->toDateTimeImmutable(),
            createdAt: $record->created_at->toDateTimeImmutable(),
            path: $record->path,
            thumbnailPath: $record->thumbnail_path,
        );
    }
}
