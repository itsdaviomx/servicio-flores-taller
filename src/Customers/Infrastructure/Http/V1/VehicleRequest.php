<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure\Http\V1;

use Workshop\Customers\Application\VehicleInput;
use Workshop\Shared\Infrastructure\Http\ApiRequest;

/**
 * Cuerpo de POST y PUT /vehicles: la representación completa. Solo tipos;
 * lo obligatorio y los formatos los valida el dominio.
 */
final class VehicleRequest extends ApiRequest
{
    public function rules(): array
    {
        $optionalText = ['nullable', 'string'];

        return [
            'customerId' => $optionalText,
            'make' => $optionalText,
            'model' => $optionalText,
            'year' => ['nullable', 'integer:strict'],
            'color' => $optionalText,
            'paintCode' => $optionalText,
            'plate' => $optionalText,
            'vin' => $optionalText,
            'notes' => $optionalText,
        ];
    }

    public function toInput(): VehicleInput
    {
        return new VehicleInput(
            customerId: $this->nullableString('customerId'),
            make: $this->nullableString('make'),
            model: $this->nullableString('model'),
            year: $this->nullableInt('year'),
            color: $this->nullableString('color'),
            paintCode: $this->nullableString('paintCode'),
            plate: $this->nullableString('plate'),
            vin: $this->nullableString('vin'),
            notes: $this->nullableString('notes'),
        );
    }
}
