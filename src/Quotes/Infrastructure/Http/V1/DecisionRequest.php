<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Http\V1;

use Workshop\Quotes\Application\DecisionInput;
use Workshop\Shared\Infrastructure\Http\ApiRequest;

/** Cuerpo de POST /quotes/{id}/decisions: `decision` y, al rechazar, `reason`. */
final class DecisionRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'decision' => ['nullable', 'string'],
            'reason' => ['nullable', 'string'],
        ];
    }

    public function toInput(): DecisionInput
    {
        return new DecisionInput(
            decision: $this->nullableString('decision'),
            reason: $this->nullableString('reason'),
        );
    }
}
