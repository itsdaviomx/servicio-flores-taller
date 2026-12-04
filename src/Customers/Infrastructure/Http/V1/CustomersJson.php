<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure\Http\V1;

use Workshop\Customers\Application\Queries\CustomerView;
use Workshop\Customers\Application\Queries\VehicleView;
use Workshop\Shared\Infrastructure\Http\ApiJson;

/** Contrato JSON de salida del módulo (camelCase). */
final class CustomersJson
{
    /** @return array<string, mixed> */
    public static function customer(CustomerView $customer): array
    {
        $json = [
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'whatsapp' => $customer->whatsapp,
            'email' => $customer->email,
            'notes' => $customer->notes,
            'taxId' => $customer->taxId,
            'legalName' => $customer->legalName,
            'taxRegime' => $customer->taxRegime,
            'taxZip' => $customer->taxZip,
            'cfdiUse' => $customer->cfdiUse,
            'vehicleCount' => $customer->vehicleCount,
            'createdAt' => ApiJson::dateTime($customer->createdAt),
            'updatedAt' => ApiJson::dateTime($customer->updatedAt),
        ];

        if ($customer->vehicles !== null) {
            $json['vehicles'] = array_map(self::vehicle(...), $customer->vehicles);
        }

        return $json;
    }

    /** @return array<string, mixed> */
    public static function vehicle(VehicleView $vehicle): array
    {
        return [
            'id' => $vehicle->id,
            'customerId' => $vehicle->customerId,
            'customerName' => $vehicle->customerName,
            'make' => $vehicle->make,
            'model' => $vehicle->model,
            'year' => $vehicle->year,
            'color' => $vehicle->color,
            'paintCode' => $vehicle->paintCode,
            'plate' => $vehicle->plate,
            'vin' => $vehicle->vin,
            'notes' => $vehicle->notes,
            'createdAt' => ApiJson::dateTime($vehicle->createdAt),
            'updatedAt' => ApiJson::dateTime($vehicle->updatedAt),
        ];
    }
}
