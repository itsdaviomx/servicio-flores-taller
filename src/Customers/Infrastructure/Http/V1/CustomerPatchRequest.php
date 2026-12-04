<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure\Http\V1;

use Workshop\Customers\Application\CustomerInput;
use Workshop\Shared\Infrastructure\Http\ApiRequest;

/** Cuerpo de PATCH /customers/{id} (JSON Merge Patch): solo lo que cambia. */
final class CustomerPatchRequest extends ApiRequest
{
    public function rules(): array
    {
        return array_fill_keys(CustomerInput::FIELDS, ['sometimes', 'nullable', 'string']);
    }

    /** @return array<string, mixed> */
    public function changes(): array
    {
        return $this->validated();
    }
}
