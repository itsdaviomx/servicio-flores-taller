<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure\Persistence;

use Workshop\Customers\Application\Queries\CustomerView;
use Workshop\Customers\Application\Queries\VehicleView;

/** Filas de Eloquent → vistas de lectura. */
final class CustomerViewMapper
{
    public static function toView(CustomerRecord $record, bool $withVehicles = false): CustomerView
    {
        return new CustomerView(
            id: $record->id,
            name: $record->name,
            phone: $record->phone,
            whatsapp: $record->whatsapp,
            email: $record->email,
            notes: $record->notes,
            taxId: $record->tax_id,
            legalName: $record->legal_name,
            taxRegime: $record->tax_regime,
            taxZip: $record->tax_zip,
            cfdiUse: $record->cfdi_use,
            vehicleCount: $record->vehicles_count ?? 0,
            createdAt: $record->created_at->toDateTimeImmutable(),
            updatedAt: $record->updated_at->toDateTimeImmutable(),
            vehicles: $withVehicles
                ? array_values($record->vehicles->map(
                    fn (VehicleRecord $vehicle): VehicleView => self::toVehicleView($vehicle, $record->name),
                )->all())
                : null,
        );
    }

    public static function toVehicleView(VehicleRecord $record, string $customerName): VehicleView
    {
        return new VehicleView(
            id: $record->id,
            customerId: $record->customer_id,
            customerName: $customerName,
            make: $record->make,
            model: $record->model,
            year: $record->year,
            color: $record->color,
            paintCode: $record->paint_code,
            plate: $record->plate,
            vin: $record->vin,
            notes: $record->notes,
            createdAt: $record->created_at->toDateTimeImmutable(),
            updatedAt: $record->updated_at->toDateTimeImmutable(),
        );
    }
}
