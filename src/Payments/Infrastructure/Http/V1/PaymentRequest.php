<?php

declare(strict_types=1);

namespace Workshop\Payments\Infrastructure\Http\V1;

use Workshop\Payments\Application\PaymentDetailsInput;
use Workshop\Payments\Application\PaymentInput;
use Workshop\Shared\Infrastructure\Http\ApiRequest;

/**
 * Cuerpo de POST /work-orders/{id}/payments. Monto y fecha van como texto
 * ("1500.00", "2026-12-05"); lo obligatorio, formatos y rangos los valida
 * el dominio.
 */
final class PaymentRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'amount' => ['nullable', 'string'],
            'paidOn' => ['nullable', 'string'],
            'method' => ['nullable', 'string'],
            'isDeposit' => ['sometimes', 'boolean:strict'],
            'invoiced' => ['sometimes', 'boolean:strict'],
            'invoiceNumber' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return self::typeMessages();
    }

    /** @return array<string, string> */
    public static function typeMessages(): array
    {
        return [
            'amount.string' => 'Envía el importe como texto, por ejemplo "1500.00".',
            'isDeposit.boolean' => 'Debe ser true o false.',
            'invoiced.boolean' => 'Debe ser true o false.',
        ];
    }

    public function toInput(): PaymentInput
    {
        return new PaymentInput(
            amount: $this->nullableString('amount'),
            details: new PaymentDetailsInput(
                paidOn: $this->nullableString('paidOn'),
                method: $this->nullableString('method'),
                isDeposit: $this->validated('isDeposit', false) === true,
                invoiced: $this->validated('invoiced', false) === true,
                invoiceNumber: $this->nullableString('invoiceNumber'),
                notes: $this->nullableString('notes'),
            ),
        );
    }
}
