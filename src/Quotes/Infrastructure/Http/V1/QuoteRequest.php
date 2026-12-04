<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Http\V1;

use Illuminate\Validation\Validator;
use Workshop\Quotes\Application\QuoteInput;
use Workshop\Quotes\Application\QuoteTermsInput;
use Workshop\Shared\Infrastructure\Http\ApiRequest;

/**
 * Cuerpo del alta (POST /quotes y PUT /quotes/{id}): vehículo, condiciones
 * y, opcionalmente, las partidas. Folio, estado y totales los pone el
 * servidor.
 */
final class QuoteRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'vehicleId' => ['nullable', 'string'],
            ...QuoteRules::terms(),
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

    public function toInput(): QuoteInput
    {
        return new QuoteInput(
            vehicleId: $this->nullableString('vehicleId'),
            terms: new QuoteTermsInput(
                issuedOn: $this->nullableString('issuedOn'),
                validUntil: $this->nullableString('validUntil'),
                discount: $this->nullableString('discount'),
                notes: $this->nullableString('notes'),
                internalNotes: $this->nullableString('internalNotes'),
            ),
            items: QuoteRules::itemInputs($this->validated('items', [])),
        );
    }
}
