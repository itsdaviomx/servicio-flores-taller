<?php

declare(strict_types=1);

namespace Workshop\Catalog\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiRequest;

/** Cuerpo de PATCH /services/{id} (JSON Merge Patch): solo lo que cambia. */
final class ServicePatchRequest extends ApiRequest
{
    public function rules(): array
    {
        // Mismos tipos que el alta, pero cada campo es opcional.
        return array_map(
            static fn (array $rules): array => in_array('sometimes', $rules, true) ? $rules : ['sometimes', ...$rules],
            ServiceRules::forCreate(),
        );
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ServiceRules::messages();
    }

    /** @return array<string, mixed> */
    public function changes(): array
    {
        return $this->validated();
    }
}
