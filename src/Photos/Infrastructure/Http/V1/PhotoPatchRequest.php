<?php

declare(strict_types=1);

namespace Workshop\Photos\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiRequest;

/** Cuerpo de PATCH /photos/{id} (JSON Merge Patch): tipo y si el cliente la ve. */
final class PhotoPatchRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'kind' => ['sometimes', 'nullable', 'string'],
            'visibleToCustomer' => ['sometimes', 'boolean:strict'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['visibleToCustomer.boolean' => 'Debe ser true o false.'];
    }

    /** @return array<string, mixed> los campos que cambian */
    public function changes(): array
    {
        return $this->validated();
    }
}
