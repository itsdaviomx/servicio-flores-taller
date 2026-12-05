<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiRequest;
use Workshop\WorkOrders\Application\StatusChangeInput;

/**
 * Cuerpo de POST /work-orders/{id}/status-changes: `status` (la etapa, puede
 * ser la misma si solo cambia la espera), `holdReason` (sin él, la orden
 * sale de la espera), `note` y `visibleToCustomer`.
 */
final class StatusChangeRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string'],
            'holdReason' => ['nullable', 'string'],
            'note' => ['nullable', 'string'],
            'visibleToCustomer' => ['sometimes', 'boolean:strict'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['visibleToCustomer.boolean' => 'Debe ser true o false.'];
    }

    public function toInput(): StatusChangeInput
    {
        return new StatusChangeInput(
            status: $this->nullableString('status'),
            holdReason: $this->nullableString('holdReason'),
            note: $this->nullableString('note'),
            visibleToCustomer: $this->validated('visibleToCustomer', false) === true,
        );
    }
}
