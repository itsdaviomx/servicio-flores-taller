<?php

declare(strict_types=1);

namespace Workshop\Portal\Domain;

/**
 * El secreto del link del portal: 256 bits aleatorios en base64url (43
 * caracteres). Se muestra una sola vez; la base guarda solo su SHA-256, así
 * que ni con una copia de la base se puede abrir un link.
 */
final readonly class PortalToken
{
    private const BYTES = 32;

    private function __construct(public string $value) {}

    public static function generate(): self
    {
        return new self(rtrim(strtr(base64_encode(random_bytes(self::BYTES)), '+/', '-_'), '='));
    }

    /** Lo que trae la URL; null si no puede ser un token (ni se busca). */
    public static function tryFrom(string $value): ?self
    {
        return preg_match('/^[A-Za-z0-9_-]{43}$/', $value) === 1 ? new self($value) : null;
    }

    public function hash(): string
    {
        return hash('sha256', $this->value);
    }
}
