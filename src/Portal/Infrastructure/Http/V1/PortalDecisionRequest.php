<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiRequest;

/** Solo tipos; las reglas de la decisión son de Cotizaciones. */
final class PortalDecisionRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'decision' => ['nullable', 'string'],
            'reason' => ['nullable', 'string'],
        ];
    }
}
