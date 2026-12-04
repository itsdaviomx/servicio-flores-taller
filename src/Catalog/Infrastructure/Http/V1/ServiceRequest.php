<?php

declare(strict_types=1);

namespace Workshop\Catalog\Infrastructure\Http\V1;

use Workshop\Catalog\Application\ServiceInput;
use Workshop\Shared\Infrastructure\Http\ApiRequest;

/**
 * Cuerpo de POST /services. Solo tipos; lo obligatorio, los formatos y los
 * rangos los valida el dominio, que reporta todos los errores juntos.
 * `active` es opcional: un servicio nuevo está activo.
 */
final class ServiceRequest extends ApiRequest
{
    public function rules(): array
    {
        return ServiceRules::forCreate();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ServiceRules::messages();
    }

    public function toInput(): ServiceInput
    {
        $active = $this->validated('active', true);

        return new ServiceInput(
            name: $this->nullableString('name'),
            category: $this->nullableString('category'),
            referencePrice: $this->nullableString('referencePrice'),
            sortOrder: $this->nullableInt('sortOrder'),
            active: is_bool($active) ? $active : true,
        );
    }
}
