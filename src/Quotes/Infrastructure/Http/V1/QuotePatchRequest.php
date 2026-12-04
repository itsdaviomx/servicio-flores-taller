<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiRequest;

/**
 * Cuerpo de PATCH /quotes/{id} (JSON Merge Patch): fechas, descuento y
 * notas. Las partidas se cambian con PUT /items; el vehículo, no.
 */
final class QuotePatchRequest extends ApiRequest
{
    public function rules(): array
    {
        return QuoteRules::terms(partial: true);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return QuoteRules::messages();
    }

    /** @return array<string, mixed> */
    public function changes(): array
    {
        return $this->validated();
    }
}
