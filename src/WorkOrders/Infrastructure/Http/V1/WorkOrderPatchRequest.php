<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Http\V1;

use Illuminate\Validation\Validator;
use Workshop\Shared\Infrastructure\Http\ApiRequest;
use Workshop\Shared\Infrastructure\Http\LineItemRules;
use Workshop\WorkOrders\Application\WorkOrderItemInput;

/**
 * Cuerpo de PATCH /work-orders/{id} (JSON Merge Patch): recepción, entrega
 * estimada, descuento, notas y, opcionalmente, `items` con la lista
 * completa. Vehículo y etapa no cambian aquí.
 */
final class WorkOrderPatchRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            ...WorkOrderRules::details(partial: true),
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

    /** @return array<string, mixed> las anotaciones que cambian */
    public function changes(): array
    {
        $changes = $this->validated();
        unset($changes['items']);

        return $changes;
    }

    /** @return list<WorkOrderItemInput>|null la lista completa, o null si no se envió */
    public function items(): ?array
    {
        return $this->has('items') ? WorkOrderRules::itemInputs($this->validated('items', [])) : null;
    }
}
