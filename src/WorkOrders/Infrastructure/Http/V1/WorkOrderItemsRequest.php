<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Http\V1;

use Illuminate\Validation\Validator;
use Workshop\Shared\Infrastructure\Http\ApiRequest;
use Workshop\Shared\Infrastructure\Http\LineItemRules;
use Workshop\WorkOrders\Application\WorkOrderItemInput;

/** Cuerpo de PUT /work-orders/{id}/items: `{"items": [...]}`, la lista completa. */
final class WorkOrderItemsRequest extends ApiRequest
{
    public function rules(): array
    {
        return LineItemRules::rules(required: true);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return LineItemRules::messages();
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            ...parent::after(),
            fn (Validator $validator) => LineItemRules::rejectUnknownFields($this->input('items'), $validator),
        ];
    }

    /** @return list<WorkOrderItemInput> */
    public function toItems(): array
    {
        return WorkOrderRules::itemInputs($this->validated('items', []));
    }
}
