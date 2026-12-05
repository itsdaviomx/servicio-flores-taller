<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http;

use RuntimeException;

/** Falta o no sirve la cabecera Idempotency-Key (400), o se reusó con otra petición (422). */
final class IdempotencyFailure extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly int $status,
        public readonly string $errorCode,
    ) {
        parent::__construct($message);
    }

    public static function missing(): self
    {
        return new self(
            'Envía la cabecera Idempotency-Key con un UUID nuevo por operación; repite el mismo solo al reintentarla.',
            400,
            'IDEMPOTENCY_KEY_REQUIRED',
        );
    }

    public static function malformed(): self
    {
        return new self('Idempotency-Key debe ser un UUID.', 400, 'IDEMPOTENCY_KEY_REQUIRED');
    }

    public static function reused(): self
    {
        return new self(
            'Esta Idempotency-Key ya se usó con otra petición. Genera una nueva para cada operación.',
            422,
            'IDEMPOTENCY_KEY_REUSED',
        );
    }
}
