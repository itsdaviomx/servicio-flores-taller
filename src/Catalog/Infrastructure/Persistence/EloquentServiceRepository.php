<?php

declare(strict_types=1);

namespace Workshop\Catalog\Infrastructure\Persistence;

use Workshop\Catalog\Domain\Service;
use Workshop\Catalog\Domain\ServiceDetails;
use Workshop\Catalog\Domain\ServiceId;
use Workshop\Catalog\Domain\ServiceRepository;
use Workshop\Shared\Domain\Money;

/** Adaptador: implementa el puerto ServiceRepository con Eloquent. */
final class EloquentServiceRepository implements ServiceRepository
{
    public function find(ServiceId $id): ?Service
    {
        $record = ServiceRecord::query()->find($id->toString());

        return $record === null ? null : $this->toDomain($record);
    }

    public function exists(ServiceId $id): bool
    {
        return ServiceRecord::query()->whereKey($id->toString())->exists();
    }

    public function nameTaken(string $name, ?ServiceId $except = null): bool
    {
        // lower() en ambos lados: SQLite compara con mayúsculas. En MySQL la
        // colación utf8mb4_unicode_ci además ignora acentos ("Pulído" = "Pulido").
        $query = ServiceRecord::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)]);

        if ($except !== null) {
            $query->whereKeyNot($except->toString());
        }

        return $query->exists();
    }

    public function save(Service $service): void
    {
        $record = ServiceRecord::query()->find($service->id()->toString()) ?? new ServiceRecord;
        $details = $service->details();

        $record->id = $service->id()->toString();
        $record->name = $details->name;
        $record->category = $details->category;
        $record->reference_price = $details->referencePrice?->toDecimal();
        $record->sort_order = $details->sortOrder;
        $record->active = $service->isActive();
        $record->save();
    }

    public function delete(ServiceId $id): void
    {
        ServiceRecord::query()->whereKey($id->toString())->delete();
    }

    private function toDomain(ServiceRecord $record): Service
    {
        return Service::restore(
            ServiceId::fromString($record->id),
            new ServiceDetails(
                $record->name,
                $record->category,
                $record->reference_price === null ? null : Money::fromDecimal($record->reference_price),
                $record->sort_order,
            ),
            $record->active,
        );
    }
}
