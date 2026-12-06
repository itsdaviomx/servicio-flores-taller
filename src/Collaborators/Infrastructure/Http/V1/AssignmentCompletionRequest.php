<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiRequest;

/** Cuerpo de POST /assignments/{id}/completion: `finishedOn` opcional (defecto: hoy). */
final class AssignmentCompletionRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['finishedOn' => ['nullable', 'string']];
    }

    public function finishedOn(): ?string
    {
        return $this->nullableString('finishedOn');
    }
}
