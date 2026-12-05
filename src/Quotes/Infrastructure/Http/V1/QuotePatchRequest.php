<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Http\V1;

use Illuminate\Validation\Validator;
use Workshop\Quotes\Application\QuoteItemInput;
use Workshop\Shared\Infrastructure\Http\ApiRequest;

/**
 * Cuerpo de PATCH /quotes/{id} (JSON Merge Patch): fechas, descuento, notas
 * y, opcionalmente, `items` con la lista completa (en Merge Patch un arreglo
 * se reemplaza entero). El vehículo no cambia.
 */
final class QuotePatchRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            ...QuoteRules::terms(partial: true),
            ...QuoteRules::items(required: false),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return QuoteRules::messages();
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            ...parent::after(),
            fn (Validator $validator) => QuoteRules::rejectUnknownItemFields($this->input('items'), $validator),
        ];
    }

    /** @return array<string, mixed> las condiciones que cambian */
    public function changes(): array
    {
        $changes = $this->validated();
        unset($changes['items']);

        return $changes;
    }

    /** @return list<QuoteItemInput>|null la lista completa, o null si no se envió */
    public function items(): ?array
    {
        return $this->has('items') ? QuoteRules::itemInputs($this->validated('items', [])) : null;
    }
}
