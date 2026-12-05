<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Http\V1;

use Illuminate\Validation\Validator;
use Workshop\Shared\Infrastructure\Http\ApiRequest;
use Workshop\Shared\Infrastructure\Http\LineItemRules;
use Workshop\WorkOrders\Application\WorkOrderInput;

/**
 * Cuerpo de POST /work-orders (orden sin cotización): vehículo, recepción y,
 * opcionalmente, partidas. Folio, etapa y totales los pone el servidor.
 */
final class WorkOrderRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'vehicleId' => ['nullable', 'string'],
            ...WorkOrderRules::details(),
            ...LineItemRules::rules(required: false),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return WorkOrderRules::messages();
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            ...parent::after(),
            fn (Validator $validator) => LineItemRules::rejectUnknownFields($this->input('items'), $validator),
        ];
    }

    public function toInput(): WorkOrderInput
    {
        return new WorkOrderInput(
            vehicleId: $this->nullableString('vehicleId'),
            details: WorkOrderRules::detailsInput($this),
            items: WorkOrderRules::itemInputs($this->validated('items', [])),
        );
    }
}
