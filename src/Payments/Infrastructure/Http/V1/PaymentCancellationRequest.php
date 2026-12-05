<?php

declare(strict_types=1);

namespace Workshop\Payments\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiRequest;

/** Cuerpo de POST /payments/{id}/cancellation: `reason`, obligatorio para el dominio. */
final class PaymentCancellationRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string']];
    }

    public function reason(): ?string
    {
        return $this->nullableString('reason');
    }
}
