<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Http\V1;

use Workshop\Collaborators\Application\AssignmentInput;
use Workshop\Shared\Infrastructure\Http\ApiRequest;

/**
 * Cuerpo de POST /work-orders/{id}/assignments. Fechas y dinero como texto
 * ("2026-12-05", "2500.00"); lo obligatorio, formatos y rangos los valida
 * el dominio.
 */
final class AssignmentRequest extends ApiRequest
{
    public function rules(): array
    {
        return array_fill_keys(AssignmentInput::FIELDS, ['nullable', 'string']);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return self::typeMessages();
    }

    /** @return array<string, string> */
    public static function typeMessages(): array
    {
        return ['agreedCost.string' => 'Envía el importe como texto, por ejemplo "2500.00".'];
    }

    public function toInput(): AssignmentInput
    {
        return new AssignmentInput(
            collaboratorId: $this->nullableString('collaboratorId'),
            scope: $this->nullableString('scope'),
            vehicleLocation: $this->nullableString('vehicleLocation'),
            sentOn: $this->nullableString('sentOn'),
            expectedBackOn: $this->nullableString('expectedBackOn'),
            agreedCost: $this->nullableString('agreedCost'),
            notes: $this->nullableString('notes'),
        );
    }
}
