<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Http\V1;

use Workshop\Collaborators\Application\CollaboratorInput;
use Workshop\Shared\Infrastructure\Http\ApiRequest;

/**
 * Cuerpo de POST /collaborators. Solo tipos; lo obligatorio, los formatos y
 * los rangos los valida el dominio, que reporta todos los errores juntos.
 */
final class CollaboratorRequest extends ApiRequest
{
    public function rules(): array
    {
        return CollaboratorRules::forCreate();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return CollaboratorRules::messages();
    }

    public function toInput(): CollaboratorInput
    {
        return new CollaboratorInput(
            contactName: $this->nullableString('contactName'),
            workshopName: $this->nullableString('workshopName'),
            specialty: $this->nullableString('specialty'),
            phone: $this->nullableString('phone'),
            whatsapp: $this->nullableString('whatsapp'),
            address: $this->nullableString('address'),
            mapsUrl: $this->nullableString('mapsUrl'),
            notes: $this->nullableString('notes'),
            active: $this->validated('active', true) !== false,
        );
    }
}
