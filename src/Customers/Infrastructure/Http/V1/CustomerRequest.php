<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure\Http\V1;

use Workshop\Customers\Application\CustomerInput;
use Workshop\Shared\Infrastructure\Http\ApiRequest;

/**
 * Cuerpo de POST y PUT /customers: la representación completa. En un PUT,
 * un campo omitido queda vacío. Aquí solo se validan tipos; lo obligatorio
 * y los formatos (teléfono, RFC…) los valida el dominio, que reporta todos
 * los errores juntos.
 */
final class CustomerRequest extends ApiRequest
{
    public function rules(): array
    {
        $optionalText = ['nullable', 'string'];

        return [
            'name' => $optionalText,
            'phone' => $optionalText,
            'whatsapp' => $optionalText,
            'email' => $optionalText,
            'notes' => $optionalText,
            'taxId' => $optionalText,
            'legalName' => $optionalText,
            'taxRegime' => $optionalText,
            'taxZip' => $optionalText,
            'cfdiUse' => $optionalText,
        ];
    }

    public function toInput(): CustomerInput
    {
        return new CustomerInput(
            name: $this->nullableString('name'),
            phone: $this->nullableString('phone'),
            whatsapp: $this->nullableString('whatsapp'),
            email: $this->nullableString('email'),
            notes: $this->nullableString('notes'),
            taxId: $this->nullableString('taxId'),
            legalName: $this->nullableString('legalName'),
            taxRegime: $this->nullableString('taxRegime'),
            taxZip: $this->nullableString('taxZip'),
            cfdiUse: $this->nullableString('cfdiUse'),
        );
    }
}
