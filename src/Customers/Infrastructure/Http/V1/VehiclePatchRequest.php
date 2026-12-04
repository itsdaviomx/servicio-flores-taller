<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure\Http\V1;

use Workshop\Customers\Application\VehicleInput;
use Workshop\Shared\Infrastructure\Http\ApiRequest;

/** Cuerpo de PATCH /vehicles/{id} (JSON Merge Patch). */
final class VehiclePatchRequest extends ApiRequest
{
    public function rules(): array
    {
        $rules = array_fill_keys(VehicleInput::FIELDS, ['sometimes', 'nullable', 'string']);
        $rules['year'] = ['sometimes', 'nullable', 'integer:strict'];

        return $rules;
    }

    /** @return array<string, mixed> */
    public function changes(): array
    {
        return $this->validated();
    }
}
