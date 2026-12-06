<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiRequest;

/** Cuerpo de PATCH /collaborators/{id} (JSON Merge Patch): solo lo que cambia. */
final class CollaboratorPatchRequest extends ApiRequest
{
    public function rules(): array
    {
        // Mismos tipos que el alta, pero cada campo es opcional.
        return array_map(
            static fn (array $rules): array => in_array('sometimes', $rules, true) ? $rules : ['sometimes', ...$rules],
            CollaboratorRules::forCreate(),
        );
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return CollaboratorRules::messages();
    }

    /** @return array<string, mixed> */
    public function changes(): array
    {
        return $this->validated();
    }
}
