<?php

declare(strict_types=1);

namespace Workshop\Payments\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiRequest;

/**
 * Cuerpo de PATCH /payments/{id} (JSON Merge Patch): fecha, forma de pago,
 * anticipo, factura y notas. `amount` se acepta solo para responder por qué
 * no se puede cambiar.
 */
final class PaymentPatchRequest extends ApiRequest
{
    public function rules(): array
    {
        $text = ['sometimes', 'nullable', 'string'];
        $boolean = ['sometimes', 'boolean:strict'];

        return [
            'amount' => ['sometimes'],
            'paidOn' => $text,
            'method' => $text,
            'isDeposit' => $boolean,
            'invoiced' => $boolean,
            'invoiceNumber' => $text,
            'notes' => $text,
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return PaymentRequest::typeMessages();
    }

    /** @return array<string, mixed> los campos que cambian */
    public function changes(): array
    {
        return $this->validated();
    }
}
