<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Persistence;

/** Respuesta guardada para repetirla tal cual si llega la misma petición. */
final readonly class StoredResponse
{
    /** @param  array<string, string>  $headers */
    public function __construct(
        public string $fingerprint,
        public int $status,
        public array $headers,
        public string $body,
    ) {}
}
