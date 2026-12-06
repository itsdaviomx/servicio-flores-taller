<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiRequest;

/** Cuerpo de POST /assignments/{id}/cancellation: el motivo, que valida el dominio. */
final class AssignmentCancellationRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string']];
    }

    public function reason(): ?string
    {
        return $this->nullableString('reason');
    }
}
