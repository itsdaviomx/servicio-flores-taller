<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Http\V1;

use Illuminate\Validation\Validator;
use Workshop\Quotes\Application\QuoteItemInput;
use Workshop\Shared\Infrastructure\Http\ApiRequest;

/** Cuerpo de PUT /quotes/{id}/items: `{"items": [...]}`, la lista completa. */
final class QuoteItemsRequest extends ApiRequest
{
    public function rules(): array
    {
        return QuoteRules::items(required: true);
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

    /** @return list<QuoteItemInput> */
    public function toItems(): array
    {
        return QuoteRules::itemInputs($this->validated('items', []));
    }
}
