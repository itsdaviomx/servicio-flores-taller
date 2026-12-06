<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Http\V1;

use Workshop\Collaborators\Application\AssignmentInput;
use Workshop\Shared\Infrastructure\Http\ApiRequest;

/** Cuerpo de PATCH /assignments/{id} (JSON Merge Patch): solo lo que cambia. */
final class AssignmentPatchRequest extends ApiRequest
{
    public function rules(): array
    {
        return array_fill_keys(AssignmentInput::FIELDS, ['sometimes', 'nullable', 'string']);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return AssignmentRequest::typeMessages();
    }

    /** @return array<string, mixed> los campos que cambian */
    public function changes(): array
    {
        return $this->validated();
    }
}
