<?php

declare(strict_types=1);

namespace Workshop\Photos\Infrastructure\Persistence;

use Illuminate\Support\Carbon;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Photos\Domain\Photo;
use Workshop\Photos\Domain\PhotoFile;
use Workshop\Photos\Domain\PhotoId;
use Workshop\Photos\Domain\PhotoKind;
use Workshop\Photos\Domain\PhotoRepository;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\WorkOrders\Domain\WorkOrderId;

/** Adaptador: implementa PhotoRepository con Eloquent. */
final class EloquentPhotoRepository implements PhotoRepository
{
    public function find(PhotoId $id): ?Photo
    {
        $record = PhotoRecord::query()->find($id->toString());

        return $record === null ? null : $this->toDomain($record);
    }

    public function save(Photo $photo): void
    {
        $record = PhotoRecord::query()->find($photo->id()->toString()) ?? new PhotoRecord;
        $file = $photo->file();

        $record->id = $photo->id()->toString();
        $record->vehicle_id = $photo->vehicleId()->toString();
        $record->work_order_id = $photo->workOrderId()?->toString();
        $record->quote_id = $photo->quoteId()?->toString();
        $record->kind = $photo->kind()->value;
        $record->path = $file->path;
        $record->thumbnail_path = $file->thumbnailPath;
        $record->width = $file->width;
        $record->height = $file->height;
        $record->bytes = $file->bytes;
        $record->visible_to_customer = $photo->isVisibleToCustomer();
        // La base guarda en UTC, como la aplicación.
        $record->taken_at = Carbon::instance($photo->takenAt())->utc();
        $record->save();
    }

    public function delete(PhotoId $id): void
    {
        PhotoRecord::query()->whereKey($id->toString())->delete();
    }

    private function toDomain(PhotoRecord $record): Photo
    {
        return Photo::restore(
            PhotoId::fromString($record->id),
            VehicleId::fromString($record->vehicle_id),
            $record->work_order_id === null ? null : WorkOrderId::fromString($record->work_order_id),
            $record->quote_id === null ? null : QuoteId::fromString($record->quote_id),
            PhotoKind::from($record->kind),
            new PhotoFile($record->path, $record->thumbnail_path, $record->width, $record->height, $record->bytes),
            $record->visible_to_customer,
            $record->taken_at->toDateTimeImmutable(),
        );
    }
}
